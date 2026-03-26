<?php
function syncZipToFolder($zipPath, $extractPath, array $protected = []) {
    $extractPath = rtrim($extractPath, '/\\');

    $zip = new ZipArchive;

    if ($zip->open($zipPath) === TRUE) {

        // Нормализуем protected пути
        $protected = array_map(function ($p) {
            return trim(str_replace('\\', '/', $p), '/');
        }, $protected);

        // 1. Получаем список файлов в архиве
        $zipFiles = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $zipFiles[] = trim($zip->getNameIndex($i), '/');
        }

        // 2. Удаляем лишние файлы
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($extractPath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            $fullPath = $file->getPathname();

            $relativePath = str_replace($extractPath . DIRECTORY_SEPARATOR, '', $fullPath);
            $relativePath = trim(str_replace('\\', '/', $relativePath), '/');

            // 🔒 Проверка: защищён ли файл или папка
            $isProtected = false;
            foreach ($protected as $p) {
                if (
                    $relativePath === $p ||
                    strpos($relativePath, $p . '/') === 0
                ) {
                    $isProtected = true;
                    break;
                }
            }

            if ($isProtected) {
                continue;
            }

            // Если файла нет в архиве — удаляем
            if (!in_array($relativePath, $zipFiles)) {
                if ($file->isDir()) {
                    if (!(new FilesystemIterator($fullPath))->valid()) {
                        rmdir($fullPath);
                    }
                } else {
                    @unlink($fullPath);
                }
            }
        }

        // 3. Распаковка (перезапишет файлы)
        $zip->extractTo($extractPath);

        $zip->close();
        return true;
    }

    return false;
}