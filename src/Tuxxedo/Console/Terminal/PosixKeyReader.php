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

namespace Tuxxedo\Console\Terminal;

use Tuxxedo\Console\ConsoleException;
use Tuxxedo\Console\Input\KeyReaderInterface;

class PosixKeyReader implements KeyReaderInterface
{
    private bool $closed = false;
    private bool $ended = false;

    /**
     * @param resource $input
     * @param \Closure(): void $restore
     */
    public function __construct(
        private readonly mixed $input,
        private readonly KeyDecoderInterface $decoder,
        private readonly \Closure $restore,
    ) {
    }

    public function __destruct()
    {
        $this->close();
    }

    public function read(): array
    {
        if ($this->closed) {
            throw ConsoleException::fromStreamNotOpen();
        }

        if ($this->ended) {
            throw ConsoleException::fromKeyInputUnavailable();
        }

        $bytes = '';

        while (\strlen($bytes) < 4096) {
            $read = [
                $this->input,
            ];

            $write = null;
            $except = null;

            if (@\stream_select($read, $write, $except, 0, 0) !== 1) {
                break;
            }

            $byte = \fread($this->input, 1);

            if ($byte === false || $byte === '') {
                $this->ended = \feof($this->input);

                break;
            }

            $bytes .= $byte;
        }

        return $this->decoder->decodeSequence($bytes);
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        ($this->restore)();
    }
}
