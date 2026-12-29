<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap/autoload.php';

use CareOfID\Config\Config;
use CareOfID\Domain\Account\ChallengeRepository;
use CareOfID\Domain\Account\EmailNormalizer;
use CareOfID\Domain\Account\PasswordPolicy;
use CareOfID\Domain\Account\PilotInvitationService;
use CareOfID\Domain\Account\SignupService;
use CareOfID\Domain\Account\UserRepository;
use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\AdminRepository;
use CareOfID\Http\Controllers\ApiAdminPilotInvitationController;
use CareOfID\Http\Controllers\ApiPilotInvitationController;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Messaging\OutboxRepository;
use CareOfID\Infrastructure\Security\ApiTokenService;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\SystemClock;

$db = (new ConnectionFactory(Config::fromEnvironment()))->connection();
// Every writable table is shadowed by a connection-local temporary copy of the
// actual migrated schema. Tests cannot enqueue real email or change real users.
foreach (['admin_users','users','pilot_invitations','outbox_messages','audit_events','rate_limit_events','api_tokens','authentication_challenges'] as $table) {
    $db->exec("CREATE TEMPORARY TABLE `pilot_test_copy_{$table}` LIKE `{$table}`");
    $db->exec("ALTER TABLE `pilot_test_copy_{$table}` RENAME TO `{$table}`");
}
$clock = new SystemClock();
$limits = new RateLimiter($db);
$outbox = new OutboxRepository($db);
$audit = new AuditRepository($db);
$invitations = new PilotInvitationService($db, new EmailNormalizer(), $outbox, $audit, $clock, 'https://example.invalid');
$tokens = new ApiTokenService($db);
$login = new AdminLoginService(new AdminRepository($db), new EmailNormalizer(), $limits, $clock);
$api = new ApiAdminPilotInvitationController($tokens, $login, $invitations, $limits, $clock, false);
$public = new ApiPilotInvitationController($invitations, $limits, $clock, false);
$password = 'Fixture-password-123';
$insert = $db->prepare('INSERT INTO admin_users(email_normalized,password_hash,display_name,role,mfa_enabled_at) VALUES(:email,:hash,:name,:role,CURRENT_TIMESTAMP(6))');
$access = [];
foreach (['superadmin','admin','viewer'] as $role) {
    $insert->execute(['email' => $role.'@example.invalid', 'hash' => password_hash($password, PASSWORD_DEFAULT), 'name' => $role, 'role' => $role]);
    $access[$role] = $tokens->issueAdminPair((int) $db->lastInsertId(), 1)['accessToken'];
}
$superId = (int) $db->query("SELECT id FROM admin_users WHERE role='superadmin'")->fetchColumn();
$checks = 0;
function expectPilot(bool $condition, string $message): void { global $checks; $checks++; if (!$condition) throw new RuntimeException($message); }
function pilotRequest(string $method = 'GET', array $body = [], ?string $token = null, array $query = [], ?int $id = null, string $ip = '192.0.2.10'): Request {
    return new Request($method, '/api/v1/admin/pilot-invitations', headers: $token === null ? [] : ['Authorization' => 'Bearer '.$token], query: $query, clientIp: $ip, userAgent: 'Pilot API test', correlationId: 'pilot-api-test', routeParams: $id === null ? [] : ['id' => (string) $id], rawBody: json_encode((object) $body, JSON_THROW_ON_ERROR));
}
function pilotPayload(Response $response, int $status): array {
    expectPilot($response->statusCode() === $status, 'Unexpected API status; expected '.$status.', got '.$response->statusCode());
    $body = json_decode($response->body(), true, 32, JSON_THROW_ON_ERROR);
    expectPilot($body['success'] === ($status < 400), 'Response success envelope does not match status.');
    return $body;
}
function lastPilotToken(PDO $db): string {
    $payload = json_decode($db->query("SELECT payload FROM outbox_messages WHERE message_type='pilot_invitation' ORDER BY id DESC LIMIT 1")->fetchColumn(), true, 32, JSON_THROW_ON_ERROR);
    parse_str((string) parse_url($payload['invitation_url'], PHP_URL_QUERY), $query);
    return $query['invite'];
}
$write = ['email' => 'invitee@example.invalid', 'validDays' => 7, 'reason' => 'Controlled integration test', 'currentPassword' => $password];

pilotPayload($api->index(pilotRequest()), 401);
foreach (['admin','viewer'] as $role) {
    pilotPayload($api->index(pilotRequest(token: $access[$role])), 403);
    pilotPayload($api->create(pilotRequest('POST', $write, $access[$role])), 403);
}
$empty = pilotPayload($api->index(pilotRequest(token: $access['superadmin'])), 200)['data'];
expectPilot($empty['invitations'] === [] && $empty['pagination']['total'] === 0 && $empty['invitationOnly'] === false, 'Initial list/policy is wrong.');
foreach ([['page' => 0], ['perPage' => 101], ['perPage' => true], ['status' => 'unknown'], ['q' => []]] as $query) pilotPayload($api->index(pilotRequest(token: $access['superadmin'], query: $query)), 422);
pilotPayload($api->create(pilotRequest('POST', array_replace($write, ['currentPassword' => 'wrong']), $access['superadmin'])), 403);
foreach ([['validDays' => 0], ['validDays' => true], ['reason' => 'short'], ['email' => 'invalid'], ['email' => []]] as $bad) pilotPayload($api->create(pilotRequest('POST', array_replace($write, $bad), $access['superadmin'])), 422);
expectPilot((int) $db->query('SELECT COUNT(*) FROM pilot_invitations')->fetchColumn() === 0, 'Rejected writes created an invitation.');

$created = pilotPayload($api->create(pilotRequest('POST', $write, $access['superadmin'])), 201)['data'];
$id = $created['invitation']['id'];
$token = lastPilotToken($db);
expectPilot($created['deliveryStatus'] === 'queued' && $created['invitation']['status'] === 'available', 'Create did not queue the correct state.');
expectPilot(!str_contains(json_encode($created), $token) && !isset($created['invitation']['token_hash']), 'Admin response leaked an invitation token.');
expectPilot(preg_match('/Z$/', $created['invitation']['expiresAt']) === 1, 'Expiry is not ISO UTC.');
pilotPayload($api->show(pilotRequest(token: $access['superadmin'], id: $id)), 200);
pilotPayload($api->show(pilotRequest(token: $access['superadmin'], id: 999999)), 404);
$filtered = pilotPayload($api->index(pilotRequest(token: $access['superadmin'], query: ['status' => 'available', 'q' => 'invitee', 'perPage' => 1])), 200)['data'];
expectPilot($filtered['pagination']['total'] === 1 && count($filtered['invitations']) === 1, 'Filtering/pagination failed.');
expectPilot(pilotPayload($api->index(pilotRequest(token: $access['superadmin'], query: ['q' => '%'])), 200)['data']['pagination']['total'] === 0, 'Search wildcard was not escaped.');
$validate = ['email' => $write['email'], 'invitationToken' => $token];
pilotPayload($public->validate(pilotRequest('POST', $validate)), 200);
pilotPayload($public->validate(pilotRequest('POST', array_replace($validate, ['email' => 'other@example.invalid']))), 422);
pilotPayload($public->validate(pilotRequest('POST', array_replace($validate, ['invitationToken' => 'bad']))), 422);
expectPilot(pilotPayload($public->policy(pilotRequest()), 200)['data']['invitationOnly'] === false, 'Public policy is wrong.');

$replacement = pilotPayload($api->create(pilotRequest('POST', $write, $access['superadmin'])), 201)['data']['invitation'];
expectPilot($invitations->find($id)['revoked_at'] !== null && $invitations->inspect($token) === null, 'Replacement did not invalidate the old token.');
$resent = pilotPayload($api->resend(pilotRequest('POST', ['currentPassword' => $password, 'reason' => 'Resend controlled invitation'], $access['superadmin'], id: $replacement['id'])), 201)['data'];
expectPilot($resent['replacesInvitationId'] === $replacement['id'] && $resent['invitation']['id'] !== $replacement['id'], 'Resend did not rotate the invitation.');
pilotPayload($api->resend(pilotRequest('POST', ['currentPassword' => $password, 'reason' => 'Retry revoked invitation'], $access['superadmin'], id: $replacement['id'])), 409);
$id = $resent['invitation']['id'];
$db->prepare('UPDATE pilot_invitations SET expires_at=TIMESTAMPADD(DAY,-1,CURRENT_TIMESTAMP(6)) WHERE id=?')->execute([$id]);
expectPilot(pilotPayload($api->show(pilotRequest(token: $access['superadmin'], id: $id)), 200)['data']['invitation']['status'] === 'expired', 'Expired state failed.');
pilotPayload($public->validate(pilotRequest('POST', ['email' => $write['email'], 'invitationToken' => lastPilotToken($db)])), 422);
$renewed = pilotPayload($api->resend(pilotRequest('POST', ['currentPassword' => $password, 'reason' => 'Renew expired invitation', 'validDays' => 14], $access['superadmin'], id: $id)), 201)['data']['invitation'];
pilotPayload($api->revoke(pilotRequest('POST', ['currentPassword' => $password, 'reason' => 'Revoke controlled invitation'], $access['superadmin'], id: $renewed['id'])), 200);
pilotPayload($api->revoke(pilotRequest('POST', ['currentPassword' => $password, 'reason' => 'Repeat controlled revocation'], $access['superadmin'], id: $renewed['id'])), 409);
pilotPayload($api->revoke(pilotRequest('POST', ['currentPassword' => $password, 'reason' => 'Missing controlled invitation'], $access['superadmin'], id: 999999)), 404);

// A queue failure must roll back both replacement and its revocation of the old link.
$atomic = $invitations->create($superId, 'atomic@example.invalid', 7, 'Atomic failure test invitation', 'test', null, 'test');
$atomicToken = lastPilotToken($db);
$db->exec('ALTER TABLE outbox_messages ADD COLUMN test_required_value INT NOT NULL');
try {
    $invitations->create($superId, 'atomic@example.invalid', 7, 'Atomic replacement failure test', 'test', null, 'test');
    throw new RuntimeException('Expected the forced queue failure.');
} catch (PDOException) {}
try {
    $invitations->resend($superId, $atomic['id'], 7, 'Atomic resend failure test', 'test', null, 'test');
    throw new RuntimeException('Expected the forced resend queue failure.');
} catch (PDOException) {}
$db->exec('ALTER TABLE outbox_messages DROP COLUMN test_required_value');
expectPilot($invitations->inspect($atomicToken) !== null && $invitations->find($atomic['id'])['revoked_at'] === null, 'Failed replacement damaged the existing invitation.');

$signup = new SignupService($db, new UserRepository($db), new ChallengeRepository($db), $outbox, $limits, new EmailNormalizer(), new PasswordPolicy(), $clock, 'https://example.invalid', true, $invitations);
$invited = $invitations->create($superId, 'signup@example.invalid', 7, 'Invited signup integration test', 'test', null, 'test');
$signupToken = lastPilotToken($db);
$badSignup = $signup->signup('different@example.invalid', 'Fixture-password-456', 'Pilot', '', 'signup-client', null, 'test', true, $signupToken);
expectPilot(!$badSignup->accepted, 'Email-bound invitation accepted a different email.');
$db->exec('ALTER TABLE outbox_messages ADD COLUMN test_required_value INT NOT NULL');
try {
    $signup->signup('signup@example.invalid', 'Fixture-password-456', 'Pilot', '', 'rollback-client', null, 'test', true, $signupToken);
    throw new RuntimeException('Expected signup queue failure.');
} catch (PDOException) {}
$db->exec('ALTER TABLE outbox_messages DROP COLUMN test_required_value');
expectPilot($invitations->inspect($signupToken) !== null, 'Failed signup consumed the invitation.');
expectPilot((int) $db->query("SELECT COUNT(*) FROM users WHERE email_normalized='signup@example.invalid'")->fetchColumn() === 0, 'Failed signup persisted a user.');
$result = $signup->signup('signup@example.invalid', 'Fixture-password-456', 'Pilot', '', 'signup-client', null, 'test', true, $signupToken);
expectPilot($result->accepted && $invitations->inspect($signupToken) === null, 'Valid signup did not consume its invitation.');
expectPilot(pilotPayload($api->show(pilotRequest(token: $access['superadmin'], id: $invited['id'])), 200)['data']['invitation']['status'] === 'used', 'Used status failed.');
pilotPayload($api->resend(pilotRequest('POST', ['currentPassword' => $password, 'reason' => 'Attempt to resend used invite'], $access['superadmin'], id: $invited['id'])), 409);
pilotPayload($api->create(pilotRequest('POST', array_replace($write, ['email' => 'signup@example.invalid']), $access['superadmin'])), 409);
expectPilot(!$signup->signup('signup@example.invalid', 'Fixture-password-456', 'Pilot', '', 'signup-client', null, 'test', true, $signupToken)->accepted, 'Consumed token was reused.');

for ($i = 0; $i < 20; $i++) pilotPayload($public->validate(pilotRequest('POST', ['email' => 'none@example.invalid', 'invitationToken' => str_repeat('0', 64)], ip: '192.0.2.99')), 422);
pilotPayload($public->validate(pilotRequest('POST', ['email' => 'none@example.invalid', 'invitationToken' => str_repeat('0', 64)], ip: '192.0.2.99')), 429);
$db->prepare("UPDATE admin_users SET status='suspended' WHERE id=?")->execute([$superId]);
pilotPayload($api->index(pilotRequest(token: $access['superadmin'])), 401);
$db->prepare("UPDATE admin_users SET status='active',role='viewer' WHERE id=?")->execute([$superId]);
pilotPayload($api->index(pilotRequest(token: $access['superadmin'])), 403);
$db->prepare("UPDATE admin_users SET role='superadmin',mfa_enabled_at=NULL WHERE id=?")->execute([$superId]);
pilotPayload($api->index(pilotRequest(token: $access['superadmin'])), 401);
$db->prepare('UPDATE admin_users SET mfa_enabled_at=CURRENT_TIMESTAMP(6) WHERE id=?')->execute([$superId]);
$db->prepare('UPDATE api_tokens SET expires_at=TIMESTAMPADD(SECOND,-1,CURRENT_TIMESTAMP(6)) WHERE token_hash=?')->execute([hash('sha256', $access['superadmin'])]);
pilotPayload($api->index(pilotRequest(token: $access['superadmin'])), 401);
$db->prepare('UPDATE api_tokens SET expires_at=TIMESTAMPADD(HOUR,1,CURRENT_TIMESTAMP(6)),revoked_at=CURRENT_TIMESTAMP(6) WHERE token_hash=?')->execute([hash('sha256', $access['superadmin'])]);
pilotPayload($api->index(pilotRequest(token: $access['superadmin'])), 401);
printf("Pilot invitation API tests passed (%d assertions; temporary tables only; no email sent).\n", $checks);
