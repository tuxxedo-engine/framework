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

namespace Tuxxedo\Console\Stream;

use Tuxxedo\Console\Terminal\TerminalSizeInterface;

class MemoryOutputStream implements OutputStreamInterface
{
    private string $bytes = '';

    public function __construct(
        public readonly bool $isTerminal = false,
        private readonly ?TerminalSizeInterface $terminalSize = null,
    ) {
    }

    public function write(
        string $bytes,
    ): void {
        $this->bytes .= $bytes;
    }

    public function terminalSize(): ?TerminalSizeInterface
    {
        return $this->terminalSize;
    }

    public function enableVirtualTerminal(): bool
    {
        return false;
    }

    public function flush(): string
    {
        $bytes = $this->bytes;
        $this->bytes = '';

        return $bytes;
    }

    public function close(): void
    {
        $this->bytes = '';
    }
}
