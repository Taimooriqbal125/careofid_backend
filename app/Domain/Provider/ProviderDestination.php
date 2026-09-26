<?php
declare(strict_types=1);
namespace CareOfID\Domain\Provider;
use InvalidArgumentException;
final class ProviderDestination
{
    public function build(string $template, string $handle): string
    {
        if ($template === '{handle}') {
            return $this->completeWebsite($handle);
        }
        if (in_array($template, [
            'https://www.linkedin.com/{handle}',
            'https://www.linkedin.com/in/{handle}',
            'https://linkedin.com/{handle}',
            'https://linkedin.com/in/{handle}',
        ], true)) {
            return $this->linkedIn($handle);
        }
        $handle = ltrim(trim($handle), '@');
        if (!preg_match('/^[\pL\pN._-]{1,100}$/u', $handle)) {
            throw new InvalidArgumentException('Use 1–100 letters, numbers, periods, underscores, or hyphens.');
        }
        if (substr_count($template, '{handle}') !== 1 || preg_match('/[\x00-\x1F\x7F]/', $template)) {
            throw new InvalidArgumentException('Provider template is invalid.');
        }
        $url = str_replace('{handle}', rawurlencode($handle), $template);
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Provider destination must be a safe HTTPS URL.');
        }
        return $url;
    }

    private function linkedIn(string $value): string
    {
        $value = trim($value);
        if (!preg_match('#^(in|company)/([\pL\pN._-]{1,100})$#u', $value, $matches)) {
            throw new InvalidArgumentException('For LinkedIn, use in/username or company/company-name.');
        }
        return 'https://www.linkedin.com/' . $matches[1] . '/' . rawurlencode($matches[2]);
    }

    private function completeWebsite(string $value): string
    {
        $url = trim($value);
        if ($url === '' || strlen($url) > 500 || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            throw new InvalidArgumentException('Enter a complete website address of up to 500 characters.');
        }
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Website addresses must be complete, safe HTTPS addresses.');
        }
        return $url;
    }
}
