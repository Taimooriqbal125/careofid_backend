<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Domain\Account\ChallengeRepository;
use CareOfID\Domain\Account\EmailNormalizer;
use CareOfID\Domain\Account\PasswordPolicy;
use CareOfID\Domain\Account\PasswordResetService;
use CareOfID\Domain\Account\LoginService;
use CareOfID\Domain\Account\SignupService;
use CareOfID\Domain\Account\PilotInvitationService;
use CareOfID\Domain\Account\UserRepository;
use CareOfID\Domain\Account\VerificationService;
use CareOfID\Domain\Account\VerificationResendService;
use CareOfID\Domain\Identity\CoidCreationService;
use CareOfID\Domain\Identity\CoidRepository;
use CareOfID\Domain\Identity\CoidValidator;
use CareOfID\Domain\Identity\ReservedCoids;
use CareOfID\Domain\Identity\PublicProfileRepository;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Controllers\CoidCreateController;
use CareOfID\Http\Controllers\PublicProfileController;
use CareOfID\Http\Controllers\DashboardController;
use CareOfID\Http\Controllers\ForgotPasswordController;
use CareOfID\Http\Controllers\HealthController;
use CareOfID\Http\Controllers\HomeController;
use CareOfID\Http\Controllers\UpgradeController;
use CareOfID\Http\Controllers\ClaimController;
use CareOfID\Domain\Claim\ClaimRepository;
use CareOfID\Domain\Claim\ClaimService;
use CareOfID\Http\Controllers\LoginFormController;
use CareOfID\Http\Controllers\LoginSubmitController;
use CareOfID\Http\Controllers\LogoutController;
use CareOfID\Http\Controllers\ResetPasswordController;
use CareOfID\Http\Controllers\SignupFormController;
use CareOfID\Http\Controllers\SignupSubmitController;
use CareOfID\Http\Controllers\VerifyController;
use CareOfID\Http\Controllers\VerificationResendController;
use CareOfID\Http\Kernel;
use CareOfID\Http\Router;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
use CareOfID\Http\View\PublicProfileCardRenderer;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Messaging\OutboxRepository;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Infrastructure\Security\LoginAttemptRepository;
use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Analytics\ProfileViewRecorder;
use CareOfID\Support\SystemClock;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Domain\Provider\ProviderDestination;
use CareOfID\Domain\Provider\HandleService;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Http\Controllers\HandlesController;
use CareOfID\Http\Controllers\ProviderForwardController;
use CareOfID\Infrastructure\Analytics\ProviderForwardRecorder;
use CareOfID\Infrastructure\Analytics\QrDownloadRecorder;
use CareOfID\Domain\Identity\ProfileQrCode;
use CareOfID\Http\Controllers\ProfileQrController;
use CareOfID\Http\Controllers\SearchController;
use CareOfID\Http\Controllers\VerificationResendFormController;
use CareOfID\Domain\Identity\PublicSearchRepository;
use CareOfID\Infrastructure\Analytics\SearchRecorder;
use CareOfID\Domain\Provider\ProviderProfileUrlParser;
use CareOfID\Domain\Account\UserProfileRepository;
use CareOfID\Domain\Account\ProfileUpdateService;
use CareOfID\Infrastructure\Storage\ProfileImageStorage;
use CareOfID\Http\Controllers\ProfileSettingsController;
use CareOfID\Http\Controllers\PublicProfileImageController;
use CareOfID\Domain\Admin\AdminRepository;
use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Claim\ClaimDecisionService;
use CareOfID\Http\AuthenticatedAdmin;
use CareOfID\Http\Controllers\AdminLoginController;
use CareOfID\Http\Controllers\AdminClaimsController;
use CareOfID\Http\Controllers\AdminLogoutController;
use CareOfID\Domain\Admin\AdminMfaService;
use CareOfID\Domain\Admin\Totp;
use CareOfID\Domain\Admin\MfaQrCode;
use CareOfID\Http\Controllers\AdminMfaController;
use CareOfID\Domain\Admin\PlaceholderCreationService;
use CareOfID\Http\Controllers\AdminPlaceholderController;
use CareOfID\Http\Controllers\AdminHomeController;
use CareOfID\Domain\Admin\SuperadminCoidRepository;
use CareOfID\Domain\Admin\SuperadminCoidService;
use CareOfID\Domain\Admin\StaffManagementService;
use CareOfID\Domain\Admin\ProviderManagementService;
use CareOfID\Domain\Admin\AdminPasswordResetService;
use CareOfID\Http\Controllers\SuperadminCoidController;
use CareOfID\Http\Controllers\AdminStaffController;
use CareOfID\Http\Controllers\AdminPilotInvitationController;
use CareOfID\Http\Controllers\AdminProvidersController;
use CareOfID\Http\Controllers\AdminCoidDirectoryController;
use CareOfID\Http\Controllers\AdminPasswordResetController;
use CareOfID\Domain\Admin\DestinationLimitService;
use CareOfID\Http\Controllers\AdminDestinationLimitController;
use CareOfID\Http\Controllers\LegalController;
use CareOfID\Http\Controllers\ContactController;
use CareOfID\Domain\Support\ContactService;
use CareOfID\Http\Controllers\AboutController;
use CareOfID\Domain\Account\AccountDeletionService;
use CareOfID\Http\Controllers\AccountDeletionController;
use CareOfID\Domain\Payment\StripeWebhookService;
use CareOfID\Http\Controllers\StripeWebhookController;
use CareOfID\Http\Controllers\SitemapController;
use CareOfID\Domain\Payment\CheckoutService;
use CareOfID\Infrastructure\Payment\StripeCheckoutGateway;
use CareOfID\Infrastructure\Payment\UnavailableCheckoutGateway;
use CareOfID\Http\Controllers\CheckoutController;
use CareOfID\Http\Controllers\BillingController;
use CareOfID\Domain\Payment\BillingService;
use CareOfID\Infrastructure\Payment\StripeSubscriptionGateway;
use CareOfID\Infrastructure\Payment\StripeRefundContext;
use CareOfID\Domain\Payment\RefundReviewService;
use CareOfID\Http\Controllers\AdminRefundController;
use CareOfID\Domain\Payment\PaymentStatusRepository;
use CareOfID\Http\Controllers\AdminPaymentsController;
use CareOfID\Http\Controllers\AdminContactController;
use CareOfID\Domain\Support\ContactTicketService;
use CareOfID\Domain\Identity\CoidChangeService;
use CareOfID\Http\Controllers\CoidChangeController;
use CareOfID\Http\Controllers\AdminCoidChangeController;
use CareOfID\Domain\Account\EmailChangeService;
use CareOfID\Http\Controllers\EmailChangeController;
use CareOfID\Domain\Account\AuthenticatedPasswordChangeService;
use CareOfID\Http\Controllers\PasswordChangeController;

require __DIR__ . '/autoload.php';

$config = Config::fromEnvironment();
date_default_timezone_set($config->string('app.timezone'));
ini_set('display_errors', $config->boolean('app.debug') ? '1' : '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
$logPath = $config->string('app.log_path');
if (is_dir(dirname($logPath)) && is_writable(dirname($logPath))) {
    ini_set('error_log', $logPath);
}

$database = new ConnectionFactory($config);
$pdo = $database->connection();
$requestPath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);$isAdminRequest=is_string($requestPath)&&($requestPath==='/admin'||str_starts_with($requestPath,'/admin/'));
$session = new Session(str_starts_with($config->string('app.url'), 'https://'),$isAdminRequest?'careofid_admin':'careofid_user',$isAdminRequest?'/admin':'/');
$isApiRequest = is_string($requestPath) && str_starts_with($requestPath, '/api/');
if (!$isApiRequest) {
    $session->start();
}
$views = new PageRenderer($config->string('app.url'));
$users = new UserRepository($pdo);
$challenges = new ChallengeRepository($pdo);
$clock = new SystemClock();
$pilotInvitations = new PilotInvitationService($pdo, new EmailNormalizer(), new OutboxRepository($pdo), new AuditRepository($pdo), $clock, $config->string('app.url'));
$signup = new SignupService(
    $pdo,
    $users,
    $challenges,
    new OutboxRepository($pdo),
    new RateLimiter($pdo),
    new EmailNormalizer(),
    new PasswordPolicy(),
    $clock,
    $config->string('app.url'),
    $config->boolean('app.pilot_invitation_only'),
    $pilotInvitations
);
$verification = new VerificationService($pdo, $users, $challenges, $clock);
$rateLimiter = new RateLimiter($pdo);
$login = new LoginService($users, new EmailNormalizer(), $rateLimiter, new LoginAttemptRepository($pdo), $clock);
$resend = new VerificationResendService(
    $pdo, $users, $challenges, new OutboxRepository($pdo), $rateLimiter,
    new EmailNormalizer(), $clock, $config->string('app.url')
);
$passwordReset = new PasswordResetService(
    $pdo, $users, $challenges, new OutboxRepository($pdo), $rateLimiter,
    new EmailNormalizer(), new PasswordPolicy(), $clock, $config->string('app.url')
);
$authenticatedUser = new AuthenticatedUser($session, $users);
$coids = new CoidRepository($pdo);
$coidValidator = new CoidValidator(new ReservedCoids());
$coidCreation = new CoidCreationService(
    $pdo,
    $coids,
    $coidValidator,
    new AuditRepository($pdo)
);
$providers = new ProviderRepository($pdo);
$providerDestination = new ProviderDestination();
$profileCards = new PublicProfileCardRenderer($providers, $providerDestination);
$destinationLimits = new DestinationLimitRepository($pdo);
$profileImages = new ProfileImageStorage(dirname(__DIR__) . '/storage/uploads-private/profile-images');
$userProfiles = new UserProfileRepository($pdo);
$passwordChanges = new AuthenticatedPasswordChangeService($pdo, new PasswordPolicy(), new OutboxRepository($pdo), new AuditRepository($pdo));
$profileSettings = new ProfileSettingsController($authenticatedUser, $userProfiles, new ProfileUpdateService($pdo, $userProfiles, $profileImages, new AuditRepository($pdo)), $session, $views);
$handles = new HandlesController(
    $authenticatedUser,
    $coids,
    $providers,
    new HandleService($pdo, $providers, $providerDestination, new AuditRepository($pdo), $destinationLimits),
    $session,
    $views,
    $destinationLimits
);
$router = new Router();
$apiTokens = new \CareOfID\Infrastructure\Security\ApiTokenService($pdo);
$apiPasswordResetCodes = new \CareOfID\Domain\Account\ApiPasswordResetCodeService(
    $pdo,
    $users,
    new OutboxRepository($pdo),
    new RateLimiter($pdo),
    new EmailNormalizer(),
    $clock
);
$apiAuth = new \CareOfID\Http\Controllers\ApiAuthController(
    $login,
    $signup,
    $verification,
    $resend,
    $passwordReset,
    $apiPasswordResetCodes,
    $users,
    $apiTokens,
    $pdo
);
$router->post('/api/v1/auth/signup', $apiAuth->signup(...));
$router->post('/api/v1/auth/verify-email', $apiAuth->verifyEmail(...));
$router->post('/api/v1/auth/resend-verification', $apiAuth->resendVerification(...));
$router->post('/api/v1/auth/login', $apiAuth->login(...));
$router->post('/api/v1/auth/refresh', $apiAuth->refresh(...));
$router->get('/api/v1/me', $apiAuth->me(...));
$router->post('/api/v1/auth/forgot-password', $apiAuth->forgotPassword(...));
$router->post('/api/v1/auth/verify-reset-code', $apiAuth->verifyResetCode(...));
$router->post('/api/v1/auth/resend-reset-code', $apiAuth->resendResetCode(...));
$router->post('/api/v1/auth/reset-password', $apiAuth->resetPassword(...));
$apiProfileUpdates = new ProfileUpdateService($pdo, $userProfiles, $profileImages, new AuditRepository($pdo));
$apiEmailChanges = new EmailChangeService($pdo, new EmailNormalizer(), new OutboxRepository($pdo), $rateLimiter, new AuditRepository($pdo), $clock);
$apiAccountDeletion = new AccountDeletionService($pdo, new AuditRepository($pdo), $profileImages);
$apiAccount = new \CareOfID\Http\Controllers\ApiAccountController(
    $pdo,
    $apiTokens,
    $userProfiles,
    $apiProfileUpdates,
    $profileImages,
    $passwordChanges,
    $apiEmailChanges,
    $apiAccountDeletion,
    new CoidRepository($pdo),
    new PublicProfileRepository($pdo),
    $providers,
    $providerDestination,
    $config->string('app.url')
);
$router->get('/api/v1/me/profile', $apiAccount->profile(...));
$router->patch('/api/v1/me/profile', $apiAccount->updateProfile(...));
$router->post('/api/v1/me/profile/image', $apiAccount->uploadProfileImage(...));
$router->get('/api/v1/me/profile/image', $apiAccount->profileImage(...));
$router->post('/api/v1/me/password', $apiAccount->changePassword(...));
$router->get('/api/v1/me/email/change-requests', $apiAccount->emailChangeState(...));
$router->post('/api/v1/me/email/change-requests', $apiAccount->startEmailChange(...));
$router->post('/api/v1/me/email/verify', $apiAccount->verifyEmailChange(...));
$router->post('/api/v1/me/email/resend', $apiAccount->resendEmailChangeCode(...));
$router->delete('/api/v1/me', $apiAccount->deleteAccount(...));
$apiContact = new \CareOfID\Http\Controllers\ApiContactController(
    $apiTokens,
    new ContactService($pdo, new OutboxRepository($pdo), $rateLimiter, new EmailNormalizer(), $clock, $config->string('mail.contact_recipient')),
    $pdo
);
$router->post('/api/v1/contact-tickets', $apiContact->submit(...));
$router->post('/api/v1/public/contact-tickets', $apiContact->submitGuest(...));
$router->get('/api/v1/me/contact-tickets', $apiContact->mine(...));
$apiCoidChanges = new CoidChangeService($pdo, $coidValidator, new AuditRepository($pdo), new OutboxRepository($pdo));
$apiCoid = new \CareOfID\Http\Controllers\ApiCoidController(
    $apiTokens,
    $coids,
    $coidCreation,
    $coidValidator,
    $apiCoidChanges,
    $providers,
    new HandleService($pdo, $providers, $providerDestination, new AuditRepository($pdo), $destinationLimits),
    $providerDestination,
    $destinationLimits,
    new ClaimService($pdo, $coidValidator, new AuditRepository($pdo)),
    new ClaimRepository($pdo)
);
$router->get('/api/v1/providers', $apiCoid->providers(...));
$router->get('/api/v1/search', new \CareOfID\Http\Controllers\ApiSearchController(new PublicSearchRepository($pdo), new ProviderProfileUrlParser($providers, $providerDestination), $providers, new SearchRecorder($pdo, $config->string('app.analytics_salt')), $clock));
$router->getPattern('/api/v1/coids/{coid}', new \CareOfID\Http\Controllers\ApiPublicProfileController($coidValidator, new PublicProfileRepository($pdo), $providers, $providerDestination, new ProfileViewRecorder($pdo, $config->string('app.analytics_salt')), $clock, $config->string('app.url')));
$router->get('/api/v1/me/destinations', $apiCoid->destinations(...));
$router->put('/api/v1/me/destinations', $apiCoid->saveDestinations(...));
$router->get('/api/v1/me/coid', $apiCoid->coid(...));
$router->post('/api/v1/me/coid', $apiCoid->createCoid(...));
$router->post('/api/v1/me/coid/change-requests', $apiCoid->requestCoidChange(...));
$router->get('/api/v1/me/coid/change-requests', $apiCoid->coidChangeState(...));
$router->post('/api/v1/me/claims', $apiCoid->submitClaim(...));
$router->get('/api/v1/me/claims', $apiCoid->claims(...));
$apiCheckoutService = new CheckoutService(
    $pdo,
    $config->boolean('stripe.configured') ? new StripeCheckoutGateway($config->string('stripe.secret_key')) : new UnavailableCheckoutGateway(),
    $clock,
    ['price' => $config->string('stripe.plus_annual_price_id'), 'app_url' => $config->string('app.url')]
);
$apiPaymentSheet = $config->boolean('stripe.configured')
    ? new \CareOfID\Domain\Payment\PaymentSheetService($pdo, $config->string('stripe.secret_key'), $config->string('stripe.publishable_key'), $config->string('stripe.plus_annual_price_id'))
    : null;
$apiSubscription = new \CareOfID\Http\Controllers\ApiSubscriptionController($apiTokens, new PaymentStatusRepository($pdo), $apiCheckoutService, $apiPaymentSheet);
$router->get('/api/v1/me/subscription', $apiSubscription->mine(...));
$router->post('/api/v1/me/subscription/checkout', $apiSubscription->checkout(...));
$router->post('/api/v1/me/subscription/payment-sheet', $apiSubscription->paymentSheet(...));
$adminRepository=new AdminRepository($pdo);$adminLogin=new AdminLoginService($adminRepository,new EmailNormalizer(),$rateLimiter,$clock);$authenticatedAdmin=new AuthenticatedAdmin($session,$adminRepository);$adminLoginController=new AdminLoginController($adminLogin,$authenticatedAdmin,$session,$views);$adminClaims=new AdminClaimsController($authenticatedAdmin,$adminRepository,$adminLogin,new ClaimDecisionService($pdo,new AuditRepository($pdo),new OutboxRepository($pdo)),$session,$views);
$adminMfaService=new AdminMfaService($pdo,new Totp(),$config->string('admin.mfa_key'),new AuditRepository($pdo));
$adminMfa=new AdminMfaController($adminRepository,$adminMfaService,new MfaQrCode(),$session,$views,$authenticatedAdmin,$adminLogin);
$apiAdminAuth=new \CareOfID\Http\Controllers\ApiAdminAuthController($pdo,$adminRepository,$adminLogin,$adminMfaService,new Totp(),$apiTokens,$rateLimiter,$clock,new EmailNormalizer(),new PasswordPolicy(),$passwordChanges,$config->string('admin.mfa_key'),$config->string('admin.bootstrap_key'));
$router->post('/api/v1/admin/bootstrap',$apiAdminAuth->bootstrap(...));
$router->post('/api/v1/admin/auth/login',$apiAdminAuth->login(...));
$router->post('/api/v1/admin/auth/mfa/enrollment',$apiAdminAuth->enrollment(...));
$router->post('/api/v1/admin/auth/mfa/enrollment/verify',$apiAdminAuth->verifyEnrollment(...));
$router->post('/api/v1/admin/auth/verify-mfa',$apiAdminAuth->verifyMfa(...));
$router->post('/api/v1/admin/auth/refresh',$apiAdminAuth->refresh(...));
$router->post('/api/v1/admin/auth/logout',$apiAdminAuth->logout(...));
$router->post('/api/v1/admin/me/password',$apiAdminAuth->changePassword(...));
$router->post('/api/v1/admin/me/mfa/recovery-codes/regenerate',$apiAdminAuth->regenerateRecoveryCodes(...));
$router->get('/api/v1/admin/me',$apiAdminAuth->me(...));
$apiAdminDestinationLimits = new \CareOfID\Http\Controllers\ApiAdminDestinationLimitController($apiTokens, $adminLogin, $destinationLimits, new DestinationLimitService($pdo, new AuditRepository($pdo)), $rateLimiter, $clock);
$router->get('/api/v1/admin/settings/destination-limit', $apiAdminDestinationLimits->show(...));
$router->post('/api/v1/admin/settings/destination-limit', $apiAdminDestinationLimits->update(...));
$apiAdminPilotInvitations = new \CareOfID\Http\Controllers\ApiAdminPilotInvitationController($apiTokens, $adminLogin, $pilotInvitations, $rateLimiter, $clock, $config->boolean('app.pilot_invitation_only'));
$router->get('/api/v1/admin/pilot-invitations', $apiAdminPilotInvitations->index(...));
$router->post('/api/v1/admin/pilot-invitations', $apiAdminPilotInvitations->create(...));
$router->getPattern('/api/v1/admin/pilot-invitations/{id}', $apiAdminPilotInvitations->show(...));
$router->postPattern('/api/v1/admin/pilot-invitations/{id}/revoke', $apiAdminPilotInvitations->revoke(...));
$router->postPattern('/api/v1/admin/pilot-invitations/{id}/resend', $apiAdminPilotInvitations->resend(...));
$apiPilotInvitations = new \CareOfID\Http\Controllers\ApiPilotInvitationController($pilotInvitations, $rateLimiter, $clock, $config->boolean('app.pilot_invitation_only'));
$router->get('/api/v1/registration-policy', $apiPilotInvitations->policy(...));
$router->post('/api/v1/pilot-invitations/validate', $apiPilotInvitations->validate(...));
$apiAdminCustomers = new \CareOfID\Http\Controllers\ApiAdminCustomerController($apiTokens, new \CareOfID\Domain\Admin\CustomerDirectoryRepository($pdo));
$router->get('/api/v1/admin/customers', $apiAdminCustomers->index(...));
$router->getPattern('/api/v1/admin/customers/{customer_id}', $apiAdminCustomers->show(...));
$placeholderCreationService=new PlaceholderCreationService($pdo,$coidValidator,$providers,$providerDestination,new AuditRepository($pdo));
$adminPlaceholder=new AdminPlaceholderController($authenticatedAdmin,$adminLogin,$providers,$placeholderCreationService,$session,$views);
$apiAdminClaims=new \CareOfID\Http\Controllers\ApiAdminClaimsController($apiTokens,$adminLogin,$pdo,new ClaimDecisionService($pdo,new AuditRepository($pdo),new OutboxRepository($pdo)),$placeholderCreationService);
$router->get('/api/v1/admin/claims',$apiAdminClaims->index(...));
$router->getPattern('/api/v1/admin/claims/{id}',$apiAdminClaims->show(...));
$router->postPattern('/api/v1/admin/claims/{id}/approve',$apiAdminClaims->approve(...));
$router->postPattern('/api/v1/admin/claims/{id}/reject',$apiAdminClaims->reject(...));
$router->post('/api/v1/admin/placeholders',$apiAdminClaims->createPlaceholder(...));
$superadminCoidRepository=new SuperadminCoidRepository($pdo);
$superadminCoidService=new SuperadminCoidService($pdo,$coidValidator,$providers,$providerDestination,new AuditRepository($pdo),$profileImages);
$superadminCoids=new SuperadminCoidController($authenticatedAdmin,$adminLogin,$superadminCoidRepository,$superadminCoidService,$providers,$session,$views,$destinationLimits);
$apiAdminCoids=new \CareOfID\Http\Controllers\ApiAdminCoidController($apiTokens,$superadminCoidRepository,$profileImages,$adminLogin,$providers,$superadminCoidService,new \CareOfID\Domain\Admin\AdminDestinationService($pdo,$providerDestination,new AuditRepository($pdo)));
$router->get('/api/v1/admin/coids',$apiAdminCoids->index(...));
$router->getPattern('/api/v1/admin/coids/{id}',$apiAdminCoids->show(...));
$router->getPattern('/api/v1/admin/coids/{id}/history',$apiAdminCoids->history(...));
$router->getPattern('/api/v1/admin/coids/{id}/profile-image',$apiAdminCoids->image(...));
$router->patchPattern('/api/v1/admin/coids/{id}',$apiAdminCoids->update(...));
$router->getPattern('/api/v1/admin/coids/{id}/destinations',$apiAdminCoids->listDestinations(...));
$router->patchPattern('/api/v1/admin/coids/{id}/destinations',$apiAdminCoids->editDestinations(...));
$router->putPattern('/api/v1/admin/coids/{id}/destinations',$apiAdminCoids->destinations(...));
$router->postPattern('/api/v1/admin/coids/{id}/profile-image',$apiAdminCoids->uploadImage(...));
$router->deletePattern('/api/v1/admin/coids/{id}/profile-image',$apiAdminCoids->deleteImage(...));
$router->deletePattern('/api/v1/admin/coids/{id}/deactivate',$apiAdminCoids->deactivate(...));
$adminDestinationLimits=new AdminDestinationLimitController($authenticatedAdmin,$adminLogin,$destinationLimits,new DestinationLimitService($pdo,new AuditRepository($pdo)),$session,$views);
$staffManagementService=new StaffManagementService($pdo,new EmailNormalizer(),new PasswordPolicy(),new AuditRepository($pdo));
$adminStaff=new AdminStaffController($authenticatedAdmin,$adminLogin,$adminRepository,$staffManagementService,$session,$views);
$apiAdminStaff=new \CareOfID\Http\Controllers\ApiAdminStaffController($apiTokens,$adminRepository,$adminLogin,$staffManagementService);
$router->get('/api/v1/admin/staff',$apiAdminStaff->listStaff(...));
$router->post('/api/v1/admin/staff',$apiAdminStaff->createStaff(...));
$router->getPattern('/api/v1/admin/staff/{id}',$apiAdminStaff->getStaff(...));
$router->patchPattern('/api/v1/admin/staff/{id}',$apiAdminStaff->updateStaff(...));
$router->postPattern('/api/v1/admin/staff/{id}/reset-mfa',$apiAdminStaff->resetStaffMfa(...));
$router->get('/api/v1/admin/superadmins',$apiAdminStaff->listSuperadmins(...));
$router->post('/api/v1/admin/superadmins',$apiAdminStaff->createSuperadmin(...));
$router->getPattern('/api/v1/admin/superadmins/{id}',$apiAdminStaff->getSuperadmin(...));
$router->putPattern('/api/v1/admin/superadmins/{id}',$apiAdminStaff->promote(...));
$router->postPattern('/api/v1/admin/superadmins/{id}/reset-mfa',$apiAdminStaff->resetSuperadminMfa(...));
$adminPilotInvitations=new AdminPilotInvitationController($authenticatedAdmin,$adminLogin,$pilotInvitations,$session,$views);
$providerManagementService=new ProviderManagementService($pdo,$providerDestination,new AuditRepository($pdo));
$adminProviders=new AdminProvidersController($authenticatedAdmin,$adminLogin,$providers,$providerManagementService,$session,$views);
$apiAdminProviders=new \CareOfID\Http\Controllers\ApiAdminProvidersController($apiTokens,$adminLogin,$providers,$providerManagementService);
$router->get('/api/v1/admin/providers',$apiAdminProviders->index(...));
$router->post('/api/v1/admin/providers',$apiAdminProviders->create(...));
$router->getPattern('/api/v1/admin/providers/{id}',$apiAdminProviders->show(...));
$router->patchPattern('/api/v1/admin/providers/{id}',$apiAdminProviders->update(...));
$adminDirectory=new AdminCoidDirectoryController($authenticatedAdmin,$superadminCoidRepository,$providers,$providerDestination,$profileImages,$views);
$adminPasswordReset=new AdminPasswordResetController(new AdminPasswordResetService($pdo,new EmailNormalizer(),new PasswordPolicy(),new OutboxRepository($pdo),$rateLimiter,new AuditRepository($pdo),$clock,$config->string('app.url')),$session,$views);
$stripeRefundContext=($config->boolean('stripe.configured') ? new StripeRefundContext($config->string('stripe.secret_key')) : new \CareOfID\Infrastructure\Payment\UnavailableRefundContext());$adminRefunds=new AdminRefundController($authenticatedAdmin,$adminLogin,$pdo,new RefundReviewService($pdo,new AuditRepository($pdo),$stripeRefundContext),$session,$views,$stripeRefundContext);
$paymentStatuses=new PaymentStatusRepository($pdo);$adminPayments=new AdminPaymentsController($authenticatedAdmin,$paymentStatuses,$views);
$apiAdminOverview=new \CareOfID\Http\Controllers\ApiAdminOverviewController($apiTokens,$paymentStatuses,$pdo);
$router->get('/api/v1/admin/dashboard',$apiAdminOverview->dashboard(...));
$router->get('/api/v1/admin/subscriptions',$apiAdminOverview->subscriptions(...));
$adminContactTickets=new ContactTicketService($pdo,new AuditRepository($pdo));
$adminContact=new AdminContactController($authenticatedAdmin,$adminContactTickets,$session,$views);
$apiAdminContact=new \CareOfID\Http\Controllers\ApiAdminContactController($apiTokens,$adminContactTickets);
$router->get('/api/v1/admin/contact-tickets',$apiAdminContact->index(...));
$router->getPattern('/api/v1/admin/contact-tickets/{id}',$apiAdminContact->show(...));
$router->patchPattern('/api/v1/admin/contact-tickets/{id}',$apiAdminContact->update(...));
$coidChanges=new CoidChangeService($pdo,$coidValidator,new AuditRepository($pdo),new OutboxRepository($pdo));$userCoidChanges=new CoidChangeController($authenticatedUser,$coidChanges,$session,$views);$adminCoidChanges=new AdminCoidChangeController($authenticatedAdmin,$adminLogin,$coidChanges,$session,$views);
$apiAdminCoidChanges=new \CareOfID\Http\Controllers\ApiAdminCoidChangeController($apiTokens,$adminLogin,$coidChanges);
$router->get('/api/v1/admin/coid-change-requests',$apiAdminCoidChanges->index(...));
$router->getPattern('/api/v1/admin/coid-change-requests/{id}',$apiAdminCoidChanges->show(...));
$router->postPattern('/api/v1/admin/coid-change-requests/{id}/approve',$apiAdminCoidChanges->approve(...));
$router->postPattern('/api/v1/admin/coid-change-requests/{id}/reject',$apiAdminCoidChanges->reject(...));
$emailChanges=new EmailChangeController($authenticatedUser,new EmailChangeService($pdo,new EmailNormalizer(),new OutboxRepository($pdo),$rateLimiter,new AuditRepository($pdo),$clock),$session,$views);
$userPasswordChange=new PasswordChangeController($passwordChanges,$session,$views,$authenticatedUser);
$adminPasswordChange=new PasswordChangeController($passwordChanges,$session,$views,null,$authenticatedAdmin);
$router->get('/admin',new AdminHomeController($authenticatedAdmin,$session,$views));
$router->get('/admin/login',$adminLoginController->form(...));
$router->post('/admin/login',$adminLoginController->submit(...));
$router->get('/admin/forgot-password',$adminPasswordReset->requestForm(...));
$router->post('/admin/forgot-password',$adminPasswordReset->request(...));
$router->get('/admin/reset-password',$adminPasswordReset->resetForm(...));
$router->post('/admin/reset-password',$adminPasswordReset->reset(...));
$router->get('/admin/password',$adminPasswordChange->adminForm(...));
$router->post('/admin/password',$adminPasswordChange->adminSubmit(...));
$router->get('/admin/mfa/setup',$adminMfa->setup(...));
$router->post('/admin/mfa/setup',$adminMfa->enable(...));
$router->get('/admin/mfa/qr',$adminMfa->qr(...));
$router->get('/admin/mfa/challenge',$adminMfa->challengeForm(...));
$router->post('/admin/mfa/challenge',$adminMfa->challenge(...));
$router->get('/admin/mfa/recovery-codes',$adminMfa->recoveryCodes(...));
$router->get('/admin/mfa/recovery-codes/regenerate',$adminMfa->regenerateForm(...));
$router->post('/admin/mfa/recovery-codes/regenerate',$adminMfa->regenerate(...));
$router->get('/admin/placeholders/new',$adminPlaceholder->form(...));
$router->post('/admin/placeholders/new',$adminPlaceholder->submit(...));
$router->get('/admin/coids',$superadminCoids->index(...));
$router->get('/admin/coids/edit',$superadminCoids->edit(...));
$router->post('/admin/coids/update',$superadminCoids->update(...));
$router->post('/admin/coids/deactivate',$superadminCoids->deactivate(...));
$router->get('/admin/settings/destination-limit',$adminDestinationLimits->form(...));
$router->post('/admin/settings/destination-limit',$adminDestinationLimits->updateGlobal(...));
$router->post('/admin/coids/destination-limit',$adminDestinationLimits->updateCoid(...));
$router->get('/admin/refunds',$adminRefunds->index(...));
$router->post('/admin/refunds/decision',$adminRefunds->decide(...));
$router->get('/admin/payments',$adminPayments->index(...));
$router->get('/admin/contact',$adminContact->index(...));
$router->post('/admin/contact/update',$adminContact->update(...));
$router->get('/admin/coid-changes',$adminCoidChanges->index(...));
$router->post('/admin/coid-changes/decision',$adminCoidChanges->decide(...));
$router->get('/admin/staff',$adminStaff->index(...));
$router->get('/admin/staff/new',$adminStaff->createForm(...));
$router->post('/admin/staff/create',$adminStaff->create(...));
$router->get('/admin/staff/edit',$adminStaff->edit(...));
$router->post('/admin/staff/update',$adminStaff->update(...));
$router->get('/admin/pilot-invitations',$adminPilotInvitations->index(...));
$router->post('/admin/pilot-invitations/create',$adminPilotInvitations->create(...));
$router->post('/admin/pilot-invitations/revoke',$adminPilotInvitations->revoke(...));
$router->get('/admin/providers',$adminProviders->index(...));
$router->get('/admin/providers/new',$adminProviders->createForm(...));
$router->post('/admin/providers/create',$adminProviders->create(...));
$router->get('/admin/providers/edit',$adminProviders->edit(...));
$router->post('/admin/providers/update',$adminProviders->update(...));
$router->get('/admin/directory',$adminDirectory->index(...));
$router->get('/admin/directory/view',$adminDirectory->view(...));
$router->get('/admin/directory/image',$adminDirectory->image(...));
$router->get('/admin/claims',$adminClaims->index(...));
$router->post('/admin/claims/decision',$adminClaims->decide(...));
$router->post('/admin/logout',new AdminLogoutController($session));
$router->get('/', new HomeController($views,$session,$destinationLimits,$config->boolean('app.pilot_invitation_only'),new PublicProfileRepository($pdo),$profileCards));
$router->get('/about',new AboutController($views));
$legal=new LegalController($views);
$router->get('/terms',$legal->terms(...));
$router->get('/coid-policy',$legal->coidPolicy(...));
$router->get('/rights',$legal->rights(...));
$router->get('/privacy',$legal->privacy(...));
$router->get('/account-deletion',$legal->accountDeletion(...));
$contact=new ContactController(new ContactService($pdo,new OutboxRepository($pdo),$rateLimiter,new EmailNormalizer(),$clock,$config->string('mail.contact_recipient')),$session,$views);
$router->get('/contact',$contact->form(...));
$router->post('/contact',$contact->submit(...));
$accountDeletion=new AccountDeletionController($authenticatedUser,new AccountDeletionService($pdo,new AuditRepository($pdo),$profileImages),$session,$views);
$router->get('/account/delete',$accountDeletion->form(...));
$router->post('/account/delete',$accountDeletion->submit(...));
$checkoutGateway=$config->boolean('stripe.configured')?new StripeCheckoutGateway($config->string('stripe.secret_key')):new UnavailableCheckoutGateway();
$checkoutService=new CheckoutService($pdo,$checkoutGateway,$clock,['price'=>$config->string('stripe.plus_annual_price_id'),'app_url'=>$config->string('app.url')]);
$router->get('/shopping', new UpgradeController($views,$authenticatedUser,$session,$config->boolean('stripe.configured'),$pdo));
$router->post('/shopping/checkout',new CheckoutController($authenticatedUser,$checkoutService,$session));
$billing=new BillingController($authenticatedUser,new BillingService($pdo,($config->boolean('stripe.configured') ? new StripeSubscriptionGateway($config->string('stripe.secret_key')) : new \CareOfID\Infrastructure\Payment\UnavailableSubscriptionGateway()),new AuditRepository($pdo)),$session);
$router->post('/shopping/cancel-renewal',$billing->cancel(...));
$router->post('/shopping/resume-renewal',$billing->resume(...));
$router->post('/shopping/refund',$billing->refund(...));
$router->get('/search', new SearchController(new PublicSearchRepository($pdo), new ProviderProfileUrlParser($providers, $providerDestination), $providers, new SearchRecorder($pdo, $config->string('app.analytics_salt')), $clock, $views));
$router->get('/health', new HealthController($database));
$router->get('/sitemap.xml',new SitemapController($pdo,$config->string('app.url')));
$router->post('/webhooks/stripe', new StripeWebhookController(new StripeWebhookService($pdo, $config->string('stripe.webhook_secret'))));
$router->get('/signup', new SignupFormController($session, $views, $config->boolean('app.pilot_invitation_only'), $pilotInvitations));
$router->post('/signup', new SignupSubmitController($signup, $session));
$verifyController=new VerifyController($verification,$views,$session);
$router->get('/verify', $verifyController);
$router->post('/verify', $verifyController);
$router->get('/verify/resend', new VerificationResendFormController($session, $views));
$router->post('/verify/resend', new VerificationResendController($resend, $session));
$router->get('/login', new LoginFormController($session, $views));
$router->post('/login', new LoginSubmitController($login, $session));
$router->post('/logout', new LogoutController($session));
$claimRepository = new ClaimRepository($pdo);
$claimController = new ClaimController($authenticatedUser, new ClaimService($pdo, $coidValidator, new AuditRepository($pdo)), $session, $views);
$router->get('/dashboard', new DashboardController($session, $authenticatedUser, $coids, $views, $claimRepository, $paymentStatuses));
$router->get('/claim', $claimController->form(...));
$router->post('/claim', $claimController->submit(...));
$coidCreate = new CoidCreateController($authenticatedUser, $coids, $coidCreation, $session, $views);
$router->get('/coid/create', $coidCreate->form(...));
$router->post('/coid/create', $coidCreate->submit(...));
$router->get('/coid/change',$userCoidChanges->form(...));
$router->post('/coid/change',$userCoidChanges->submit(...));
$router->get('/account/email',$emailChanges->form(...));
$router->post('/account/email',$emailChanges->start(...));
$router->post('/account/email/verify',$emailChanges->verify(...));
$router->post('/account/email/resend',$emailChanges->resend(...));
$router->get('/account/password',$userPasswordChange->userForm(...));
$router->post('/account/password',$userPasswordChange->userSubmit(...));
$router->get('/profile', $profileSettings->form(...));
$router->post('/profile', $profileSettings->submit(...));
$router->get('/handles', $handles->form(...));
$router->post('/handles', $handles->submit(...));
$forgot = new ForgotPasswordController($passwordReset, $session, $views);
$router->get('/forgot-password', $forgot->form(...));
$router->post('/forgot-password', $forgot->submit(...));
$reset = new ResetPasswordController($passwordReset, $session, $views);
$router->get('/reset-password', $reset->form(...));
$router->post('/reset-password', $reset->submit(...));
$router->getPattern('/{coid}/qr-code.svg', new ProfileQrController($coidValidator, new PublicProfileRepository($pdo), new ProfileQrCode(), new QrDownloadRecorder($pdo, $config->string('app.analytics_salt')), $clock, $config->string('app.url')));
$router->getPattern('/{coid}/profile-image', new PublicProfileImageController($coidValidator, new PublicProfileRepository($pdo), $profileImages));
$router->getPattern('/{coid}/{provider}', new ProviderForwardController($coidValidator, $providers, $providerDestination, new ProviderForwardRecorder($pdo, $config->string('app.analytics_salt')), $clock));
$router->getPattern('/{coid}', new PublicProfileController(
    $coidValidator,
    new PublicProfileRepository($pdo),
    new ProfileViewRecorder($pdo, $config->string('app.analytics_salt')),
    $clock,
    $views,
    $providers,
    $providerDestination,
    $authenticatedUser,
    $session,
    $profileCards
));

return new Kernel($router, $config);
