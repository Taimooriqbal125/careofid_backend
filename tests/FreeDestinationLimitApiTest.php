<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap/autoload.php';

use CareOfID\Config\Config;
use CareOfID\Domain\Account\EmailNormalizer;
use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\AdminRepository;
use CareOfID\Domain\Admin\DestinationLimitService;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Http\Controllers\ApiAdminDestinationLimitController;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Security\ApiTokenService;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\SystemClock;

$db = (new ConnectionFactory(Config::fromEnvironment()))->connection();
// All writes target connection-local temporary copies, including settings/audit.
foreach (['admin_users','api_tokens','rate_limit_events','application_settings','audit_events','users','coids','entitlements','user_provider_handles'] as $table) {
    $db->exec("CREATE TEMPORARY TABLE `free_limit_test_{$table}` LIKE `{$table}`");
    $db->exec("ALTER TABLE `free_limit_test_{$table}` RENAME TO `{$table}`");
}
$clock = new SystemClock();
$rateLimiter = new RateLimiter($db);
$tokens = new ApiTokenService($db);
$limits = new DestinationLimitRepository($db);
$login = new AdminLoginService(new AdminRepository($db), new EmailNormalizer(), $rateLimiter, $clock);
$api = new ApiAdminDestinationLimitController($tokens, $login, $limits, new DestinationLimitService($db, new AuditRepository($db)), $rateLimiter, $clock);
$password = 'Fixture-free-limit-123';
$access = [];
foreach (['superadmin','admin','viewer'] as $role) {
    $statement = $db->prepare('INSERT INTO admin_users(email_normalized,password_hash,display_name,role,mfa_enabled_at) VALUES(?,?,?,?,CURRENT_TIMESTAMP(6))');
    $statement->execute([$role.'@example.invalid', password_hash($password, PASSWORD_DEFAULT), $role, $role]);
    $access[$role] = $tokens->issueAdminPair((int) $db->lastInsertId(), 1)['accessToken'];
}
$checks = 0;
function freeLimitExpect(bool $condition, string $message): void { global $checks; $checks++; if (!$condition) throw new RuntimeException($message); }
function freeLimitRequest(?string $token = null, array $body = []): Request {
    return new Request('POST', '/api/v1/admin/settings/destination-limit', headers: $token === null ? [] : ['Authorization' => 'Bearer '.$token], clientIp: '192.0.2.55', userAgent: 'Free limit API test', correlationId: 'free-limit-test', rawBody: json_encode((object) $body, JSON_THROW_ON_ERROR));
}
function freeLimitResponse(Response $response, int $status): array {
    freeLimitExpect($response->statusCode() === $status, 'Unexpected status: '.$response->statusCode().' expected '.$status);
    $body = json_decode($response->body(), true, 32, JSON_THROW_ON_ERROR);
    freeLimitExpect($body['success'] === ($status < 400), 'Invalid success envelope.');
    return $body;
}
$body = ['limit' => 8, 'reason' => 'Controlled free-plan limit update', 'currentPassword' => $password];
freeLimitResponse($api->show(freeLimitRequest()), 401);
freeLimitResponse($api->update(freeLimitRequest(body: $body)), 401);
foreach (['admin','viewer'] as $role) {
    freeLimitResponse($api->show(freeLimitRequest($access[$role])), 403);
    freeLimitResponse($api->update(freeLimitRequest($access[$role], $body)), 403);
}
$initial = freeLimitResponse($api->show(freeLimitRequest($access['superadmin'])), 200)['data'];
freeLimitExpect($initial['freeLimit'] === 4 && $initial['paidLimit'] === 20 && $initial['history'] === [], 'Default settings/history are incorrect.');
freeLimitResponse($api->update(freeLimitRequest($access['superadmin'], array_replace($body, ['currentPassword' => 'wrong']))), 403);
foreach ([0, -1, 101, true, 4.5, '4.5', [], null] as $invalid) {
    freeLimitResponse($api->update(freeLimitRequest($access['superadmin'], array_replace($body, ['limit' => $invalid]))), 422);
}
foreach (['short', str_repeat('x', 1001), []] as $reason) {
    freeLimitResponse($api->update(freeLimitRequest($access['superadmin'], array_replace($body, ['reason' => $reason]))), 422);
}
freeLimitExpect($limits->globalFreeLimit() === 4 && $limits->globalHistory() === [], 'Rejected update changed settings/history.');

$ids = [];
foreach (['regular','grandfathered','override','paid','unlimited'] as $type) {
    $db->prepare("INSERT INTO users(email_normalized,password_hash,first_name,last_name,lifecycle_state,has_unlimited_destinations) VALUES(?,?,?,NULL,'active',?)")->execute([$type.'@example.invalid', password_hash('Fixture-user-123', PASSWORD_DEFAULT), $type, $type === 'unlimited' ? 1 : 0]);
    $user = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO coids(user_id,coid,coid_lc,free_limit_floor,free_limit_review_at,destination_limit_override) VALUES(?,?,?,?,TIMESTAMPADD(YEAR,1,CURRENT_TIMESTAMP(6)),?)")->execute([$user, 'test-'.$type, 'test-'.$type, $type === 'grandfathered' ? 6 : 4, $type === 'override' ? 9 : null]);
    $ids[$type] = ['user' => $user, 'coid' => (int) $db->lastInsertId()];
    if ($type === 'paid') $db->prepare("INSERT INTO entitlements(user_id,plan,status) VALUES(?,'paid','active')")->execute([$user]);
}
for ($i = 1; $i <= 5; $i++) $db->prepare("INSERT INTO user_provider_handles(coid_id,provider_id,handle_value,status) VALUES(?,?,?,'active')")->execute([$ids['regular']['coid'], $i, 'fixture-'.$i]);
$saved = freeLimitResponse($api->update(freeLimitRequest($access['superadmin'], $body)), 200)['data'];
freeLimitExpect($saved['freeLimit'] === 8 && $saved['paidLimit'] === 20 && count($saved['history']) === 1, 'Valid update did not return refreshed settings/history.');
$entry = $saved['history'][0];
freeLimitExpect($entry['oldLimit'] === 4 && $entry['newLimit'] === 8 && $entry['reason'] === $body['reason'], 'Audit values or fallback old limit are incorrect.');
freeLimitExpect($entry['changedBy']['email'] === 'superadmin@example.invalid' && str_ends_with($entry['changedAt'], 'Z'), 'History attribution/UTC format failed.');
freeLimitExpect($limits->effectiveForUser($ids['regular']['user'])['limit'] === 8, 'Increased global limit did not apply.');
freeLimitExpect($limits->effectiveForUser($ids['override']['user'])['limit'] === 9, 'COID-specific override changed.');
freeLimitExpect($limits->effectiveForUser($ids['paid']['user'])['limit'] === 20, 'Paid limit changed.');
freeLimitExpect($limits->effectiveForUser($ids['unlimited']['user'])['limit'] === null, 'Unlimited entitlement changed.');

$lowered = freeLimitResponse($api->update(freeLimitRequest($access['superadmin'], array_replace($body, ['limit' => 3]))), 200)['data'];
freeLimitExpect($lowered['freeLimit'] === 3 && $lowered['history'][0]['oldLimit'] === 8 && count($lowered['history']) === 2, 'History is not newest-first.');
freeLimitExpect($limits->effectiveForUser($ids['grandfathered']['user']) === ['limit' => 6, 'source' => 'grandfathered'], 'Grandfathered floor was incorrectly lowered.');
freeLimitExpect((int) $db->query('SELECT COUNT(*) FROM user_provider_handles')->fetchColumn() === 5, 'Lowering the limit removed destinations.');
$db->prepare('UPDATE coids SET free_limit_review_at=TIMESTAMPADD(DAY,-1,CURRENT_TIMESTAMP(6)) WHERE id=?')->execute([$ids['grandfathered']['coid']]);
freeLimitExpect($limits->effectiveForUser($ids['grandfathered']['user']) === ['limit' => 3, 'source' => 'global'], 'Due annual review did not adopt the global limit.');

// Fail audit insertion and ensure that the settings update rolls back with it.
$db->exec('ALTER TABLE audit_events ADD COLUMN test_required_value INT NOT NULL');
try {
    $api->update(freeLimitRequest($access['superadmin'], array_replace($body, ['limit' => 9])));
    throw new RuntimeException('Expected forced audit failure.');
} catch (PDOException) {}
$db->exec('ALTER TABLE audit_events DROP COLUMN test_required_value');
freeLimitExpect($limits->globalFreeLimit() === 3 && count($limits->globalHistory()) === 2, 'Failed audit did not roll back the limit.');
$db->exec("UPDATE admin_users SET role='viewer' WHERE email_normalized='superadmin@example.invalid'");
freeLimitResponse($api->show(freeLimitRequest($access['superadmin'])), 403);
$db->exec("UPDATE admin_users SET role='superadmin',mfa_enabled_at=NULL WHERE email_normalized='superadmin@example.invalid'");
freeLimitResponse($api->show(freeLimitRequest($access['superadmin'])), 401);
$db->exec("UPDATE admin_users SET mfa_enabled_at=CURRENT_TIMESTAMP(6) WHERE email_normalized='superadmin@example.invalid'");
$db->prepare('UPDATE api_tokens SET revoked_at=CURRENT_TIMESTAMP(6) WHERE token_hash=?')->execute([hash('sha256', $access['superadmin'])]);
freeLimitResponse($api->show(freeLimitRequest($access['superadmin'])), 401);
printf("Free destination limit API tests passed (%d assertions; temporary tables only; live limits unchanged).\n", $checks);
