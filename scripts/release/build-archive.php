<?php

declare(strict_types=1);

// Build an artifact only. This script never creates tags, publishes or deploys.
function requireRelease(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function releaseGit(array $args): string
{
    $process = proc_open(['git', ...$args], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    requireRelease(is_resource($process), 'Git is unavailable.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    requireRelease(proc_close($process) === 0, 'Git failed: '.implode(' ', $args));

    return trim((string) $output);
}

function allowedReleaseEntry(string $entry): bool
{
    if ($entry === '.env.example') {
        return true;
    }

    return !preg_match('~(?:^|/)(?:\.env[^/]*|auth\.json|\.git|node_modules|public/storage|public/hot)(?:/|$)~i', $entry)
        && !preg_match('~(?:\.sqlite3?(?:-(?:wal|shm|journal))?|\.log|\.pem|\.key)$~i', $entry)
        && (!str_starts_with($entry, 'storage/') || str_ends_with($entry, '/') || str_ends_with($entry, '/.gitignore'))
        && (!str_starts_with($entry, 'bootstrap/cache/') || in_array($entry, ['bootstrap/cache/', 'bootstrap/cache/.gitignore'], true));
}

$zip = null;
$output = null;
$complete = false;

try {
    [$script, $tag, $directory] = array_pad($argv, 3, '');
    requireRelease(count($argv) === 3 && $directory !== '', 'Usage: php scripts/release/build-archive.php v<VERSION> <new-output-directory>');
    requireRelease(class_exists(ZipArchive::class), 'PHP ZipArchive is required.');
    requireRelease(is_file('VERSION') && is_file('artisan'), 'Run from the Featherly repository root.');
    $version = trim((string) file_get_contents('VERSION'));
    $number = '(?:0|[1-9][0-9]*)';
    requireRelease((bool) preg_match("/^{$number}\\.{$number}\\.{$number}(?:-(?:alpha|beta|rc)\\.[1-9][0-9]*)?$/D", $version),
        'VERSION must be X.Y.Z or X.Y.Z-alpha.N, -beta.N, or -rc.N.');
    requireRelease($tag === 'v'.$version, 'The requested tag does not match VERSION.');
    requireRelease(releaseGit(['status', '--porcelain', '--untracked-files=normal']) === '', 'A clean release checkout is required.');
    $commit = releaseGit(['rev-parse', 'HEAD']);
    requireRelease(releaseGit(['rev-parse', '--verify', 'refs/tags/'.$tag.'^{commit}']) === $commit,
        'The release tag must point to HEAD.');
    foreach (['vendor/autoload.php', 'public/build/manifest.json'] as $required) {
        requireRelease(is_file($required), 'Missing build input: '.$required);
    }
    requireRelease(!is_file('vendor/phpunit/phpunit/phpunit'), 'Install non-development Composer dependencies before packaging.');

    $paths = ['app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'storage',
        'artisan', 'composer.json', 'composer.lock', 'VERSION', '.env.example'];
    if (releaseGit(['ls-tree', '--name-only', 'HEAD', 'lang']) === 'lang') {
        $paths[] = 'lang';
    }
    requireRelease(mkdir($directory), 'Output directory must be new and its parent must already exist.');
    $output = realpath($directory).DIRECTORY_SEPARATOR.'featherly-'.$version.'.zip';
    releaseGit(['archive', '--format=zip', '--output='.$output, $commit, '--', ...$paths]);

    $zip = new ZipArchive();
    requireRelease($zip->open($output) === true, 'Cannot open the release archive.');
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = (string) $zip->getNameIndex($i);
        requireRelease($zip->getExternalAttributesIndex($i, $os, $attributes), 'Missing archive attributes: '.$entry);
        requireRelease(allowedReleaseEntry($entry) && (($attributes >> 16) & 0170000) !== 0120000,
            'Unexpected local file or symbolic link in source archive: '.$entry);
    }
    requireRelease($zip->addFromString('CHANGELOG.md', releaseGit(['show', $commit.':CHANGELOG.md'])."\n"),
        'Cannot archive the changelog.');
    foreach (['vendor', 'public/build'] as $root) {
        requireRelease(!is_link($root), 'Build input may not be a symbolic link: '.$root);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $entry = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
            requireRelease($file->isFile() && allowedReleaseEntry($entry), 'Unexpected build file: '.$entry);
            $source = $file->getPathname();
            if ($file->isLink()) {
                $resolved = realpath($source);
                $vendor = realpath('vendor').DIRECTORY_SEPARATOR;
                // Composer dist packages can ship links to their own documentation.
                // Store the internal regular file, never a ZIP link or a local path.
                requireRelease($root === 'vendor' && $resolved !== false && str_starts_with($resolved, $vendor)
                    && allowedReleaseEntry('vendor/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($resolved, strlen($vendor)))),
                    'Unexpected build symlink: '.$entry);
                $source = $resolved;
            }
            requireRelease($zip->addFile($source, $entry), 'Cannot archive '.$entry);
        }
    }
    foreach (['artisan', 'bootstrap/app.php', 'public/index.php', 'vendor/autoload.php', 'public/build/manifest.json', 'VERSION'] as $required) {
        requireRelease($zip->locateName($required) !== false, 'Release archive is missing '.$required);
    }
    requireRelease($zip->close(), 'Cannot finalize the release archive.');
    $zip = null;
    $hash = hash_file('sha256', $output);
    requireRelease(is_string($hash), 'Cannot calculate the release checksum.');
    $metadata = [
        'version' => $version,
        'tag' => $tag,
        'commit' => $commit,
        'archive' => basename($output),
        'sha256' => $hash,
    ];
    requireRelease(file_put_contents($directory.'/build-metadata.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n") !== false,
        'Cannot write build metadata.');
    $complete = true;
    fwrite(STDOUT, $output.PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
} finally {
    if (!$complete && $output !== null && is_file($output)) {
        if ($zip instanceof ZipArchive && $zip->filename !== '') {
            $zip->close();
        }
        unlink($output);
    }
}

exit($complete ? 0 : 1);
