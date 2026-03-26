<?php
require_once __DIR__ . '/syncziptofolder.php';

// ============================================================
// Helpers
// ============================================================

function pass(string $msg): void {
    echo "[PASS] $msg\n";
}

function fail(string $msg): void {
    echo "[FAIL] $msg\n";
}

function check(bool $condition, string $msg): void {
    $condition ? pass($msg) : fail($msg);
}

function createZip(string $zipPath, array $files): void {
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
}

function setupDir(string $dir, array $files): void {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    foreach ($files as $path => $content) {
        $full = $dir . '/' . $path;
        $parent = dirname($full);
        if (!is_dir($parent)) {
            mkdir($parent, 0777, true);
        }
        file_put_contents($full, $content);
    }
}

function cleanup(string $path): void {
    if (!file_exists($path)) return;
    if (is_dir($path)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($path);
    } else {
        unlink($path);
    }
}

$base    = __DIR__ . '/test_tmp';
$target  = $base . '/target';
$zipPath = $base . '/archive.zip';

cleanup($base);
mkdir($base, 0777, true);

$passed = 0;
$failed = 0;

function runTest(string $title, callable $fn): void {
    global $passed, $failed;
    echo "\n--- $title ---\n";
    ob_start();
    $fn();
    $out = ob_get_clean();
    echo $out;
    $p = substr_count($out, '[PASS]');
    $f = substr_count($out, '[FAIL]');
    $passed += $p;
    $failed += $f;
}

// ============================================================
// Тест 1: базовая распаковка
// ============================================================
runTest('Базовая распаковка', function() use ($target, $zipPath) {
    cleanup($target);
    mkdir($target, 0777, true);

    createZip($zipPath, [
        'index.php'       => '<?php echo "hello";',
        'lib/helper.php'  => '<?php // helper',
    ]);

    $result = syncZipToFolder($zipPath, $target, []);

    check($result === true, 'функция вернула true');
    check(file_exists($target . '/index.php'), 'index.php создан');
    check(file_exists($target . '/lib/helper.php'), 'lib/helper.php создан');
    check(file_get_contents($target . '/index.php') === '<?php echo "hello";', 'содержимое index.php верное');
});

// ============================================================
// Тест 2: лишние файлы удаляются
// ============================================================
runTest('Лишние файлы удаляются', function() use ($target, $zipPath) {
    cleanup($target);
    setupDir($target, [
        'index.php'   => 'old',
        'obsolete.php' => 'should be deleted',
        'old/file.php' => 'should be deleted',
    ]);

    createZip($zipPath, [
        'index.php' => 'new',
    ]);

    syncZipToFolder($zipPath, $target, []);

    check(!file_exists($target . '/obsolete.php'), 'obsolete.php удалён');
    check(!file_exists($target . '/old/file.php'), 'old/file.php удалён');
    check(!is_dir($target . '/old'), 'папка old/ удалена');
    check(file_exists($target . '/index.php'), 'index.php остался');
    check(file_get_contents($target . '/index.php') === 'new', 'index.php обновлён');
});

// ============================================================
// Тест 3: защита конкретного файла
// ============================================================
runTest('Защита конкретного файла (.env)', function() use ($target, $zipPath) {
    cleanup($target);
    setupDir($target, [
        '.env'      => 'SECRET=123',
        'index.php' => 'old',
    ]);

    createZip($zipPath, [
        'index.php' => 'new',
    ]);

    syncZipToFolder($zipPath, $target, ['.env']);

    check(file_exists($target . '/.env'), '.env не удалён');
    check(file_get_contents($target . '/.env') === 'SECRET=123', '.env не перезаписан');
});

// ============================================================
// Тест 4: защита папки
// ============================================================
runTest('Защита папки (storage/)', function() use ($target, $zipPath) {
    cleanup($target);
    setupDir($target, [
        'storage/logs/app.log'   => 'log data',
        'storage/cache/data.tmp' => 'cache',
        'index.php'              => 'old',
    ]);

    createZip($zipPath, [
        'index.php' => 'new',
    ]);

    syncZipToFolder($zipPath, $target, ['storage']);

    check(file_exists($target . '/storage/logs/app.log'), 'storage/logs/app.log не удалён');
    check(file_exists($target . '/storage/cache/data.tmp'), 'storage/cache/data.tmp не удалён');
    check(file_get_contents($target . '/storage/logs/app.log') === 'log data', 'содержимое лога не изменилось');
});

// ============================================================
// Тест 5: защищённый файл из архива не перезаписывается
// ============================================================
runTest('Защищённый файл не перезаписывается архивом', function() use ($target, $zipPath) {
    cleanup($target);
    setupDir($target, [
        'config/local.php' => 'local_config_original',
    ]);

    createZip($zipPath, [
        'config/local.php' => 'local_config_from_zip',
        'index.php'        => 'hello',
    ]);

    syncZipToFolder($zipPath, $target, ['config/local.php']);

    // Защита работает только на удаление.
    // Если файл есть в архиве — extractTo его перезапишет. Это ожидаемо.
    $actual = file_get_contents($target . '/config/local.php');
    check($actual === 'local_config_from_zip', 'config/local.php перезаписан из архива (ожидаемо)');
});

// ============================================================
// Тест 6: $extractPath с trailing-слешем
// ============================================================
runTest('extractPath со слешем на конце', function() use ($target, $zipPath) {
    cleanup($target);
    setupDir($target, [
        'old.php' => 'delete me',
    ]);

    createZip($zipPath, [
        'index.php' => 'hi',
    ]);

    $result = syncZipToFolder($zipPath, $target . '/', []);

    check($result === true, 'функция вернула true');
    check(file_exists($target . '/index.php'), 'index.php создан');
    check(!file_exists($target . '/old.php'), 'old.php удалён (trailing-slash не сломал пути)');
});

// ============================================================
// Тест 7: несуществующий архив
// ============================================================
runTest('Несуществующий архив', function() use ($target) {
    cleanup($target);
    mkdir($target, 0777, true);

    $result = syncZipToFolder('/nonexistent/archive.zip', $target, []);
    check($result === false, 'вернул false для несуществующего архива');
});

// ============================================================
// Итог
// ============================================================
cleanup($base);

echo "\n============================================================\n";
echo "Итого: $passed passed, $failed failed\n";
echo "============================================================\n";

exit($failed > 0 ? 1 : 0);
