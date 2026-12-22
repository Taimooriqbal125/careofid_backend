<?php

declare(strict_types=1);

namespace CareOfID\Config;

use InvalidArgumentException;

final class Config
{
    /** @param array<string, mixed> $values */
    private function __construct(private array $values)
    {
    }

    public static function fromEnvironment(): self
    {
        EnvironmentLoader::load(dirname(__DIR__, 2) . '/.env');

        $required = ['APP_ANALYTICS_SALT', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];

        foreach ($required as $name) {
            $value = getenv($name);
            if ($value === false || trim($value) === '') {
                throw new InvalidArgumentException(sprintf('Required configuration %s is missing.', $name));
            }
        }

        $environment = self::environment('APP_ENV', 'production');
        $mfaKey = self::environment('ADMIN_MFA_KEY', $environment === 'local' ? self::environment('APP_ANALYTICS_SALT') : null);
        if (strlen($mfaKey) < 32) {
            throw new InvalidArgumentException('ADMIN_MFA_KEY must contain at least 32 characters.');
        }
        $debug = filter_var(self::environment('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOL);
        $mailEncryption = strtolower(self::environment('MAIL_ENCRYPTION', 'none'));
        if (!in_array($mailEncryption, ['none', 'ssl', 'tls'], true)) {
            throw new InvalidArgumentException('MAIL_ENCRYPTION must be none, ssl, or tls.');
        }
        if ($environment !== 'local' && $debug) {
            throw new InvalidArgumentException('APP_DEBUG must be false outside the local environment.');
        }
        $appUrl = self::environment('APP_URL', 'http://localhost');
        if (in_array($environment, ['staging', 'production'], true) && !str_starts_with($appUrl, 'https://')) {
            throw new InvalidArgumentException('APP_URL must use HTTPS outside the local environment.');
        }
        $databasePort = (int) self::environment('DB_PORT');
        if ($databasePort < 1 || $databasePort > 65535) {
            throw new InvalidArgumentException('DB_PORT must be a valid TCP port.');
        }
        $mailPort = (int) self::environment('MAIL_PORT', '1025');
        if ($mailPort < 1 || $mailPort > 65535) {
            throw new InvalidArgumentException('MAIL_PORT must be a valid TCP port.');
        }
        $mailUsername = self::environment('MAIL_USERNAME', '');
        $mailPassword = self::environment('MAIL_PASSWORD', '');
        $fromAddress = strtolower(self::environment('MAIL_FROM_ADDRESS', 'no-reply@careofid.local'));
        $allowedRecipients = self::environment('MAIL_ALLOWED_RECIPIENTS', '');
        $contactRecipient = strtolower(self::environment('CONTACT_RECIPIENT', 'contact-form@careofid.com'));
        if (filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false || filter_var($contactRecipient, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('MAIL_FROM_ADDRESS and CONTACT_RECIPIENT must be valid email addresses.');
        }
        if ($environment === 'production') {
            if ($mailEncryption === 'none') {
                throw new InvalidArgumentException('Encrypted SMTP is required in production.');
            }
            if ($mailUsername === '' || $mailPassword === '') {
                throw new InvalidArgumentException('SMTP authentication credentials are required in production.');
            }
            if ($allowedRecipients !== '') {
                throw new InvalidArgumentException('MAIL_ALLOWED_RECIPIENTS must be empty in production.');
            }
            if (!str_ends_with($fromAddress, '@careofid.com')) {
                throw new InvalidArgumentException('Production mail must use a careofid.com sender address.');
            }
        }

        $stripeSecret = self::environment('STRIPE_SECRET_KEY', '');
        $stripePublishable = self::environment('STRIPE_PUBLISHABLE_KEY', '');
        $stripeProduct = self::environment('STRIPE_PLUS_PRODUCT_ID', '');
        $stripePrice = self::environment('STRIPE_PLUS_ANNUAL_PRICE_ID', '');
        $stripeFoundingCoupon = self::environment('STRIPE_FOUNDING_COUPON_ID', '');
        $stripeIntroCoupon = self::environment('STRIPE_INTRO_2026_COUPON_ID', '');
        $stripeWebhookSecret = self::environment('STRIPE_WEBHOOK_SECRET', '');
        $stripeValues = [$stripeSecret, $stripePublishable, $stripeWebhookSecret, $stripeProduct, $stripePrice];
        $stripeConfigured = count(array_filter($stripeValues, static fn (string $value): bool => $value !== '')) === count($stripeValues);
        if (!$stripeConfigured && count(array_filter($stripeValues, static fn (string $value): bool => $value !== '')) > 0) {
            throw new InvalidArgumentException('Stripe configuration is incomplete. Supply the API, webhook, product, and annual price values.');
        }
        if ($stripeConfigured && (!str_starts_with($stripeSecret, 'sk_') || !str_starts_with($stripePublishable, 'pk_') || !str_starts_with($stripeProduct, 'prod_') || !str_starts_with($stripePrice, 'price_'))) {
            throw new InvalidArgumentException('Stripe API, product, or price identifier has an invalid prefix.');
        }
        if ($stripeConfigured && !str_starts_with($stripeWebhookSecret, 'whsec_')) {
            throw new InvalidArgumentException('Stripe webhook secret has an invalid prefix.');
        }
        if ($environment !== 'production' && $stripeConfigured && (!str_starts_with($stripeSecret, 'sk_test_') || !str_starts_with($stripePublishable, 'pk_test_'))) {
            throw new InvalidArgumentException('Non-production environments must use Stripe test keys.');
        }
        if ($environment === 'production' && $stripeConfigured && (!str_starts_with($stripeSecret, 'sk_live_') || !str_starts_with($stripePublishable, 'pk_live_'))) {
            throw new InvalidArgumentException('Production must use Stripe live keys.');
        }

        return new self([
            'app' => [
                'environment' => $environment,
                'debug' => $debug,
                'url' => $appUrl,
                'timezone' => self::environment('APP_TIMEZONE', 'UTC'),
                'analytics_salt' => self::environment('APP_ANALYTICS_SALT'),
                'log_path' => self::environment('APP_LOG_PATH', dirname(__DIR__, 2) . '/storage/logs/php-error.log'),
                'pilot_invitation_only' => filter_var(self::environment('PILOT_INVITATION_ONLY', 'false'), FILTER_VALIDATE_BOOL),
            ],
            'database' => [
                'host' => self::environment('DB_HOST'),
                'port' => $databasePort,
                'database' => self::environment('DB_DATABASE'),
                'username' => self::environment('DB_USERNAME'),
                'password' => self::environment('DB_PASSWORD'),
            ],
            'mail' => [
                'host' => self::environment('MAIL_HOST', 'localhost'),
                'port' => $mailPort,
                'encryption' => $mailEncryption,
                'username' => $mailUsername,
                'password' => $mailPassword,
                'from_address' => $fromAddress,
                'from_name' => self::environment('MAIL_FROM_NAME', 'CareOfID Local'),
                'allowed_recipients' => $allowedRecipients,
                'contact_recipient' => $contactRecipient,
            ],
            'admin' => [
                'mfa_key' => $mfaKey,
                'bootstrap_key' => self::environment('ADMIN_BOOTSTRAP_KEY', ''),
            ],
            'stripe' => [
                'configured' => $stripeConfigured,
                'secret_key' => $stripeSecret,
                'publishable_key' => $stripePublishable,
                'webhook_secret' => $stripeWebhookSecret,
                'plus_product_id' => $stripeProduct,
                'plus_annual_price_id' => $stripePrice,
                'founding_coupon_id' => $stripeFoundingCoupon,
                'intro_2026_coupon_id' => $stripeIntroCoupon,
            ],
        ]);
    }

    public function string(string $key): string
    {
        $value = $this->get($key);
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('Configuration %s is not a string.', $key));
        }

        return $value;
    }

    public function integer(string $key): int
    {
        $value = $this->get($key);
        if (!is_int($value)) {
            throw new InvalidArgumentException(sprintf('Configuration %s is not an integer.', $key));
        }

        return $value;
    }

    public function boolean(string $key): bool
    {
        $value = $this->get($key);
        if (!is_bool($value)) {
            throw new InvalidArgumentException(sprintf('Configuration %s is not a boolean.', $key));
        }

        return $value;
    }

    private function get(string $key): mixed
    {
        $value = $this->values;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                throw new InvalidArgumentException(sprintf('Unknown configuration key %s.', $key));
            }
            $value = $value[$segment];
        }

        return $value;
    }

    private static function environment(string $name, ?string $default = null): string
    {
        $value = getenv($name);
        if ($value !== false && $value !== '') {
            return $value;
        }

        if ($default !== null) {
            return $default;
        }

        throw new InvalidArgumentException(sprintf('Required configuration %s is missing.', $name));
    }
}
