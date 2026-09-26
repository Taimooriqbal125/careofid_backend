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
$session->start();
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
$adminRepository=new AdminRepository($pdo);$adminLogin=new AdminLoginService($adminRepository,new EmailNormalizer(),$rateLimiter,$clock);$authenticatedAdmin=new AuthenticatedAdmin($session,$adminRepository);$adminLoginController=new AdminLoginController($adminLogin,$authenticatedAdmin,$session,$views);$adminClaims=new AdminClaimsController($authenticatedAdmin,$adminRepository,$adminLogin,new ClaimDecisionService($pdo,new AuditRepository($pdo),new OutboxRepository($pdo)),$session,$views);
$adminMfa=new AdminMfaController($adminRepository,new AdminMfaService($pdo,new Totp(),$config->string('admin.mfa_key'),new AuditRepository($pdo)),new MfaQrCode(),$session,$views,$authenticatedAdmin,$adminLogin);
$adminPlaceholder=new AdminPlaceholderController($authenticatedAdmin,$adminLogin,$providers,new PlaceholderCreationService($pdo,$coidValidator,$providers,$providerDestination,new AuditRepository($pdo)),$session,$views);
$superadminCoids=new SuperadminCoidController($authenticatedAdmin,$adminLogin,new SuperadminCoidRepository($pdo),new SuperadminCoidService($pdo,$coidValidator,$providers,$providerDestination,new AuditRepository($pdo),$profileImages),$providers,$session,$views,$destinationLimits);
$adminDestinationLimits=new AdminDestinationLimitController($authenticatedAdmin,$adminLogin,$destinationLimits,new DestinationLimitService($pdo,new AuditRepository($pdo)),$session,$views);
$adminStaff=new AdminStaffController($authenticatedAdmin,$adminLogin,$adminRepository,new StaffManagementService($pdo,new EmailNormalizer(),new PasswordPolicy(),new AuditRepository($pdo)),$session,$views);
$adminPilotInvitations=new AdminPilotInvitationController($authenticatedAdmin,$adminLogin,$pilotInvitations,$session,$views);
$adminProviders=new AdminProvidersController($authenticatedAdmin,$adminLogin,$providers,new ProviderManagementService($pdo,$providerDestination,new AuditRepository($pdo)),$session,$views);
$adminDirectory=new AdminCoidDirectoryController($authenticatedAdmin,new SuperadminCoidRepository($pdo),$providers,$providerDestination,$profileImages,$views);
$adminPasswordReset=new AdminPasswordResetController(new AdminPasswordResetService($pdo,new EmailNormalizer(),new PasswordPolicy(),new OutboxRepository($pdo),$rateLimiter,new AuditRepository($pdo),$clock,$config->string('app.url')),$session,$views);
$stripeRefundContext=($config->boolean('stripe.configured') ? new StripeRefundContext($config->string('stripe.secret_key')) : new \CareOfID\Infrastructure\Payment\UnavailableRefundContext());$adminRefunds=new AdminRefundController($authenticatedAdmin,$adminLogin,$pdo,new RefundReviewService($pdo,new AuditRepository($pdo),$stripeRefundContext),$session,$views,$stripeRefundContext);
$paymentStatuses=new PaymentStatusRepository($pdo);$adminPayments=new AdminPaymentsController($authenticatedAdmin,$paymentStatuses,$views);
$adminContact=new AdminContactController($authenticatedAdmin,new ContactTicketService($pdo,new AuditRepository($pdo)),$session,$views);
$coidChanges=new CoidChangeService($pdo,$coidValidator,new AuditRepository($pdo),new OutboxRepository($pdo));$userCoidChanges=new CoidChangeController($authenticatedUser,$coidChanges,$session,$views);$adminCoidChanges=new AdminCoidChangeController($authenticatedAdmin,$adminLogin,$coidChanges,$session,$views);
$emailChanges=new EmailChangeController($authenticatedUser,new EmailChangeService($pdo,new EmailNormalizer(),new OutboxRepository($pdo),$rateLimiter,new AuditRepository($pdo),$clock),$session,$views);
$passwordChanges=new AuthenticatedPasswordChangeService($pdo,new PasswordPolicy(),new OutboxRepository($pdo),new AuditRepository($pdo));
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
