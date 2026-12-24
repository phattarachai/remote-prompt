<?php

namespace Phattarachai\RemotePrompt;

/**
 * Checks the values a project's .rh.json (or the machine config) hands to ssh, scp and ~/.ssh/config: a host that
 * starts with "-" would be read as an ssh option, and a newline in a Host block field would add a line of its own.
 */
final class SshValue
{
    private const string NAME = '[A-Za-z0-9_][A-Za-z0-9_.-]*';

    /**
     * An ssh destination: an alias or host name, optionally user@ in front.
     */
    public static function host(string $value, string $field = 'host'): string
    {
        return self::match($value, '/^(?:'.self::NAME.'@)?'.self::NAME.'$/D', $field, 'an ssh alias or host name');
    }

    /**
     * A HostName line: a name, an IPv4 address or a bare IPv6 address.
     */
    public static function hostName(string $value, string $field = 'hostname'): string
    {
        return self::match($value, '/^[A-Za-z0-9_:][A-Za-z0-9_.:-]*$/D', $field, 'a host name or IP address');
    }

    public static function user(string $value, string $field = 'user'): string
    {
        return self::match($value, '/^'.self::NAME.'$/D', $field, 'a user name');
    }

    public static function port(string $value, string $field = 'port'): string
    {
        return preg_match('/^[1-9][0-9]{0,4}$/D', $value) === 1 && (int) $value <= 65535
            ? $value
            : throw new UserError(self::invalid($value, $field, 'a port number (1–65535)'));
    }

    /**
     * A gcloud instance, project or zone name, which goes into a ProxyCommand that a shell runs.
     */
    public static function gcloudName(string $value, string $field): string
    {
        return self::match($value, '/^[A-Za-z0-9][A-Za-z0-9_.:-]*$/D', $field, 'a gcloud name');
    }

    /**
     * A file path for an IdentityFile line: one line, not an option.
     */
    public static function path(string $value, string $field): string
    {
        return self::match($value, '/^(?!-)[^\x00-\x1f\x7f"]+$/D', $field, 'a file path');
    }

    /**
     * Any value written into a Host block: one line.
     */
    public static function line(string $value, string $field): string
    {
        return preg_match('/[\x00-\x1f\x7f]/', $value) === 1 ? throw new UserError(self::invalid($value, $field, 'one line of text')) : $value;
    }

    private static function match(string $value, string $pattern, string $field, string $expected): string
    {
        return preg_match($pattern, $value) === 1 ? $value : throw new UserError(self::invalid($value, $field, $expected));
    }

    private static function invalid(string $value, string $field, string $expected): string
    {
        return "{$field} ".json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)." is not {$expected}.";
    }
}
