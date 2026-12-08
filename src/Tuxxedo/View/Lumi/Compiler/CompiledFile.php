<?php

/**
 * Tuxxedo Engine
 *
 * This file is part of the Tuxxedo Engine framework and is licensed under
 * the MIT license.
 *
 * Copyright (C) 2026 Kalle Sommer Nielsen <kalle@php.net>
 */

declare(strict_types=1);

namespace Tuxxedo\View\Lumi\Compiler;

readonly class CompiledFile implements CompiledFileInterface
{
    public function __construct(
        public string $sourceFile,
        public string $sourceCode,
    ) {
    }

    public function save(
        string $file,
    ): void {
        if (!$this->saveTo($file)) {
            throw CompilerException::fromCannotSave(
                name: $this->sourceFile,
                path: $file,
            );
        }
    }

    #[\NoDiscard]
    public function saveTo(
        string $file,
    ): bool {
        $directory = \dirname($file);

        if (
            !\is_dir($directory) &&
            !@\mkdir($directory, permissions: 0755, recursive: true) &&
            !\is_dir($directory)
        ) {
            return false; // @codeCoverageIgnore
        }

        $temporary = $directory . \DIRECTORY_SEPARATOR . '.' . \basename($file) . '.' . \bin2hex(\random_bytes(8)) . '.tmp';

        if (
            @\file_put_contents($temporary, $this->sourceCode) === false ||
            !@\rename($temporary, $file)
        ) {
            @\unlink($temporary);

            return false;
        }

        return true;
    }
}
