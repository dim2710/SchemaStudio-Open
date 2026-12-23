<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }

function opensslCommand(array $arguments): string {
    $binary = getenv('SCHEMASTUDIO_OPENSSL') ?: 'openssl';
    $process = proc_open(array_merge([$binary], $arguments), [STDIN, ['pipe','w'], ['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start OpenSSL.');
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $output === false) {
        throw new RuntimeException('OpenSSL command failed: '.trim((string)$error));
    }
    return $output;
}

function publisherFingerprint(string $publicKey): string {
    $description = opensslCommand(['pkey','-pubin','-in',$publicKey,'-text_pub','-noout']);
    if (strpos($description, 'ED25519 Public-Key:') !== 0) throw new RuntimeException('Expected an Ed25519 public key.');
    return hash('sha256', opensslCommand(['pkey','-pubin','-in',$publicKey,'-outform','DER']));
}

function writeExclusive(string $path, string $contents, array &$created): void {
    $file = @fopen($path, 'xb');
    if (!$file) throw new RuntimeException('Output already exists or cannot be created: '.basename($path));
    $created[] = $path;
    try {
        if (fwrite($file, $contents) !== strlen($contents)) throw new RuntimeException('Incomplete output.');
    } finally { fclose($file); }
}

function inside(string $file, string $directory): bool {
    $prefix = rtrim($directory, '/\\').DIRECTORY_SEPARATOR;
    return DIRECTORY_SEPARATOR === '\\' ? stripos($file, $prefix) === 0 : strpos($file, $prefix) === 0;
}

$temps = [];
$created = [];
$exit = 1;
try {
    $mode = $argv[1] ?? '';
    if (($mode !== 'sign' || $argc !== 4) && ($mode !== 'verify' || $argc !== 5)) {
        throw new RuntimeException('Usage: php distribution.php sign PACKAGE PRIVATE_KEY | verify PACKAGE PUBLIC_KEY TRUSTED_SHA256');
    }
    $package = realpath($argv[2]);
    $key = realpath($argv[3]);
    if (!$package || !is_file($package) || !preg_match('/^schemastudio-[0-9]+\.[0-9]+\.[0-9]+-pl[0-9]*\.transport\.zip$/D', basename($package))
        || !$key || !is_file($key)) throw new RuntimeException('Expected a SchemaStudio transport and an existing key file.');
    $hash = hash_file('sha256', $package);
    if ($hash === false) throw new RuntimeException('Cannot hash the transport.');
    $directory = dirname($package);
    $manifestPath = $directory.'/SHA256SUMS';
    $signaturePath = $directory.'/SHA256SUMS.sig';
    $manifest = $hash.'  '.basename($package)."\n";

    if ($mode === 'sign') {
        if (inside($key, dirname(__DIR__)) || inside($key, $directory)) {
            throw new RuntimeException('Keep the private key outside the source and artifact directories.');
        }
        $public = tempnam(sys_get_temp_dir(), 'ss-public-');
        if ($public === false) throw new RuntimeException('Cannot stage the public key.');
        $temps[] = $public;
        opensslCommand(['pkey','-in',$key,'-pubout','-out',$public]);
        $fingerprint = publisherFingerprint($public);
        $message = tempnam(sys_get_temp_dir(), 'ss-sums-');
        if ($message === false) throw new RuntimeException('Cannot stage the manifest.');
        $temps[] = $message;
        if (file_put_contents($message, $manifest) !== strlen($manifest)) throw new RuntimeException('Cannot stage the manifest.');
        $signature = opensslCommand(['pkeyutl','-sign','-rawin','-inkey',$key,'-in',$message]);
        if (strlen($signature) !== 64) throw new RuntimeException('Unexpected Ed25519 signature length.');
        $publicBytes = file_get_contents($public);
        if ($publicBytes === false) throw new RuntimeException('Cannot read the public key.');
        writeExclusive($manifestPath, $manifest, $created);
        writeExclusive($signaturePath, $signature, $created);
        writeExclusive($directory.'/publisher.pem', $publicBytes, $created);
        printf("PASS signed manifest\nPublisher public-key SHA256: %s\n", $fingerprint);
    } else {
        $trusted = strtolower($argv[4]);
        if (!preg_match('/^[a-f0-9]{64}$/D', $trusted) || !hash_equals($trusted, publisherFingerprint($key))) {
            throw new RuntimeException('Publisher key fingerprint does not match the independent trusted value.');
        }
        if (!is_file($manifestPath) || !is_file($signaturePath) || filesize($signaturePath) !== 64) {
            throw new RuntimeException('Missing manifest or Ed25519 signature.');
        }
        opensslCommand(['pkeyutl','-verify','-rawin','-pubin','-inkey',$key,'-in',$manifestPath,'-sigfile',$signaturePath]);
        if (file_get_contents($manifestPath) !== $manifest) throw new RuntimeException('Package does not match the signed manifest.');
        printf("PASS Ed25519 signature and package SHA256\nSHA256: %s\n", $hash);
    }
    $exit = 0;
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL '.$e->getMessage().PHP_EOL);
    foreach ($created as $path) unlink($path);
} finally {
    foreach ($temps as $path) unlink($path);
}
exit($exit);
