<?php

namespace Phattarachai\RemotePrompt;

final readonly class SshHost
{
    /**
     * @param  list<string>  $aliases
     */
    public function __construct(
        public array $aliases,
        public ?string $hostName = null,
        public ?string $user = null,
        public ?string $port = null,
        public ?string $identityFile = null,
        public ?string $proxyCommand = null,
    ) {}

    public function alias(): string
    {
        return $this->aliases[0];
    }

    public function answersTo(string $host): bool
    {
        return in_array($host, $this->aliases, true) || $this->hostName === $host;
    }

    public function viaGcloud(): bool
    {
        return str_contains((string) $this->proxyCommand, 'gcloud');
    }

    /**
     * The Host block as ssh config text; a value with a line break is refused, since it would add a directive.
     */
    public function block(): string
    {
        $lines = ['Host '.SshValue::line(implode(' ', $this->aliases), 'Host')];

        foreach (['HostName' => $this->hostName, 'User' => $this->user, 'Port' => $this->port, 'IdentityFile' => $this->identityFile, 'ProxyCommand' => $this->proxyCommand] as $key => $value) {
            if ($value !== null && $value !== '') {
                $lines[] = "    {$key} ".SshValue::line($value, $key);
            }
        }

        return implode("\n", $lines)."\n";
    }

    public function describe(): string
    {
        $where = ($this->user !== null ? $this->user.'@' : '').($this->hostName ?? $this->alias()).($this->port !== null && $this->port !== '22' ? ':'.$this->port : '');

        return $this->viaGcloud() ? "{$where} via IAP" : $where;
    }
}
