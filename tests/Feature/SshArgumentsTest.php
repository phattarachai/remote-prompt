<?php

use Phattarachai\RemotePrompt\Ssh;
use Phattarachai\RemotePrompt\SshHost;
use Phattarachai\RemotePrompt\SshValue;
use Phattarachai\RemotePrompt\Target;
use Phattarachai\RemotePrompt\UserError;

beforeEach(function () {
    $this->project = tempDir('project');
    exec('cd '.escapeshellarg($this->project).' && git init -q -b main');
});

/**
 * @param  list<array<string, string>>  $targets
 * @param  array<string, mixed>  $hosts
 */
function committedRhJson(string $dir, array $targets, array $hosts = []): void
{
    file_put_contents($dir.'/.rh.json', json_encode(['targets' => $targets] + ($hosts === [] ? [] : ['hosts' => $hosts])));
}

it('puts the destination after -- in every ssh and scp call', function () {
    $ssh = new Ssh($this->runner);
    file_in($this->server, 'a.txt', 'a');

    $ssh->exec('deploy@shop-prod', 'true');
    $ssh->stream('shop-prod', 'true');
    $ssh->download('shop-prod', $this->server.'/a.txt', $this->server.'/b.txt');
    $ssh->upload('shop-prod', $this->server.'/a.txt', $this->server.'/c.txt');

    [$exec, $stream, $download, $upload] = $this->runner->commands;

    expect(array_slice($exec, -3))->toBe(['--', 'deploy@shop-prod', 'true'])
        ->and(array_slice($stream, -3))->toBe(['--', 'shop-prod', 'true'])
        ->and(array_slice($download, -3))->toBe(['--', "shop-prod:{$this->server}/a.txt", $this->server.'/b.txt'])
        ->and(array_slice($upload, -3))->toBe(['--', $this->server.'/a.txt', "shop-prod:{$this->server}/c.txt"])
        ->and(file_get_contents($this->server.'/c.txt'))->toBe('a');
});

it('never hands ssh a host that would read as an option', function () {
    (new Ssh($this->runner))->exec('-oProxyCommand=touch /tmp/rh-pwned', 'true');
})->throws(UserError::class, 'is not an ssh alias or host name');

it('refuses a malicious host or run_as in a committed .rh.json before running anything', function (array $target, string $error) {
    committedRhJson($this->project, [['name' => 'prod', 'path' => '/var/www/shop'] + $target]);

    [$code, $output] = rh(['artisan', 'about'], $this->project);

    expect($code)->toBe(1)
        ->and($output)->toContain($error)
        ->and($this->runner->commands)->toBe([]);
})->with([
    'option as host' => [['host' => '-oProxyCommand=touch /tmp/rh-pwned'], 'Target prod: host "-oProxyCommand=touch /tmp/rh-pwned" is not an ssh alias or host name.'],
    'option as user' => [['host' => '-oProxyCommand=x@shop-prod'], 'is not an ssh alias or host name'],
    'host with a space' => [['host' => 'shop-prod -v'], 'is not an ssh alias or host name'],
    'host with a newline' => [['host' => "shop-prod\n"], 'is not an ssh alias or host name'],
    'run_as as an option' => [['host' => 'shop-prod', 'run_as' => '-s'], 'Target prod: run_as "-s" is not a user name.'],
]);

it('refuses a malicious hosts entry in .rh.json instead of writing it to ~/.ssh/config', function (array $host, string $error) {
    committedRhJson($this->project, [['name' => 'prod', 'host' => 'shop-prod', 'path' => '/var/www/shop']], ['shop-prod' => $host]);

    [$code, $output] = rh(['doctor'], $this->project);

    expect($code)->toBe(1)
        ->and($output)->toContain($error)
        ->and($output)->not->toContain('Host shop-prod')
        ->and(file_exists($this->home.'/.ssh/config.d/rh.conf'))->toBeFalse();
})->with([
    'directive in port' => [['hostname' => '203.0.113.9', 'port' => "22\n    ProxyCommand touch /tmp/rh-pwned"], 'hosts.shop-prod.port'],
    'port out of range' => [['hostname' => '203.0.113.9', 'port' => 70000], 'is not a port number'],
    'directive in user' => [['hostname' => '203.0.113.9', 'user' => "deploy\n    ProxyCommand touch /tmp/rh-pwned"], 'hosts.shop-prod.user'],
    'option as user' => [['hostname' => '203.0.113.9', 'user' => '-oProxyCommand=x'], 'is not a user name'],
    'option as hostname' => [['hostname' => '-oProxyCommand=x'], 'is not a host name or IP address'],
    'shell in an IAP instance' => [['gcp_iap' => ['instance' => 'vm; touch /tmp/rh-pwned']], 'hosts.shop-prod.gcp_iap.instance'],
    'shell in an IAP zone' => [['gcp_iap' => ['instance' => 'vm', 'zone' => 'a $(id)']], 'hosts.shop-prod.gcp_iap.zone'],
]);

it('still shows the Host block of a well-formed hosts entry', function () {
    committedRhJson($this->project, [['name' => 'prod', 'host' => 'shop-prod', 'path' => '/var/www/shop']], [
        'shop-prod' => ['hostname' => '203.0.113.9', 'user' => 'deploy', 'port' => 2222, 'identity_file' => '~/.ssh/id_ed25519'],
    ]);

    [$code, $output] = rh(['doctor'], $this->project);

    expect($code)->toBe(1)
        ->and($output)->toContain('Host shop-prod', 'HostName 203.0.113.9', 'User deploy', 'Port 2222', 'IdentityFile ~/.ssh/id_ed25519');
});

it('accepts ordinary hosts, users and ports', function () {
    expect(new Target('prod', 'deploy@shop-prod.example.com', '/var/www', runAs: 'www-data'))->toBeInstanceOf(Target::class)
        ->and(SshValue::hostName('2001:db8::1'))->toBe('2001:db8::1')
        ->and(SshValue::port('22'))->toBe('22')
        ->and(SshValue::port('65535'))->toBe('65535');
});

it('rejects ports that are not one number in range', function (string $port) {
    SshValue::port($port);
})->throws(UserError::class)->with(['0', '65536', '022', '22 ', "22\n", '-p', '']);

it('refuses to write a Host block field that spans lines', function () {
    (new SshHost(['box'], 'box.example.com', "deploy\nProxyCommand x"))->block();
})->throws(UserError::class, 'User');
