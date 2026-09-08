<?php
declare(strict_types=1);

$root = dirname(__DIR__);

$directories = [
    $root . DIRECTORY_SEPARATOR . 'src',
    $root . DIRECTORY_SEPARATOR . 'tests',
];

$files = [];

foreach ($directories as $directory) {
    if (!is_dir($directory)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS
        )
    );

    foreach ($iterator as $file) {
        if (
            $file instanceof SplFileInfo
            && $file->isFile()
            && strtolower(
                $file->getExtension()
            ) === 'php'
        ) {
            $files[] = $file->getPathname();
        }
    }
}

sort($files);

$failed = false;

foreach ($files as $file) {
    $command = escapeshellarg(PHP_BINARY)
        . ' -l '
        . escapeshellarg($file)
        . ' 2>&1';

    $output = [];
    $exitCode = 0;

    exec($command, $output, $exitCode);

    if ($exitCode !== 0) {
        $failed = true;

        fwrite(
            STDERR,
            "[FAIL] {$file}"
            . PHP_EOL
            . implode(PHP_EOL, $output)
            . PHP_EOL
        );

        continue;
    }

    fwrite(
        STDOUT,
        "[OK] {$file}"
        . PHP_EOL
    );
}

exit($failed ? 1 : 0);
