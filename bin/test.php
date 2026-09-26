<?php

declare(strict_types=1);

ob_start();

require dirname(__DIR__) . '/tests/FoundationTest.php';
require dirname(__DIR__) . '/tests/AuthenticationTest.php';
require dirname(__DIR__) . '/tests/AuthenticationLifecycleTest.php';
require dirname(__DIR__) . '/tests/PilotInvitationTest.php';
require dirname(__DIR__) . '/tests/EmailChangeTest.php';
require dirname(__DIR__) . '/tests/AuthenticatedPasswordChangeTest.php';
require dirname(__DIR__) . '/tests/CoidCreationTest.php';
require dirname(__DIR__) . '/tests/CoidChangeTest.php';
require dirname(__DIR__) . '/tests/PublicProfileTest.php';
require dirname(__DIR__) . '/tests/PublicLaunchTest.php';
require dirname(__DIR__) . '/tests/ProviderHandleTest.php';
require dirname(__DIR__) . '/tests/DestinationLimitTest.php';
require dirname(__DIR__) . '/tests/PublicSearchTest.php';
require dirname(__DIR__) . '/tests/ProfileSettingsTest.php';
require dirname(__DIR__) . '/tests/ClaimTest.php';
require dirname(__DIR__) . '/tests/AdminAuthenticationTest.php';
require dirname(__DIR__) . '/tests/AdminPlaceholderTest.php';
require dirname(__DIR__) . '/tests/SuperadminCoidTest.php';
require dirname(__DIR__) . '/tests/StaffManagementTest.php';
require dirname(__DIR__) . '/tests/ProviderManagementTest.php';
require dirname(__DIR__) . '/tests/AdminPasswordResetTest.php';
require dirname(__DIR__) . '/tests/ContactTest.php';
require dirname(__DIR__) . '/tests/AccountDeletionTest.php';
require dirname(__DIR__) . '/tests/PaymentLifecycleTest.php';
require dirname(__DIR__) . '/tests/CheckoutPendingTest.php';
require dirname(__DIR__) . '/tests/RefundAndExpiryTest.php';
require dirname(__DIR__) . '/tests/RetentionTest.php';
ob_end_flush();
