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

class WindowsKeyReader implements KeyReaderInterface
{
    private bool $closed = false;
    private bool $ended = false;
    private string $buffer = '';

    /**
     * @param resource $process
     * @param resource $output
     * @param resource $errors
     */
    public function __construct(
        private readonly mixed $process,
        private readonly mixed $output,
        private readonly mixed $errors,
        private readonly KeyDecoderInterface $decoder,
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

        while (true) {
            $read = [
                $this->output,
            ];

            $write = null;
            $except = null;

            if (@\stream_select($read, $write, $except, 0, 0) !== 1) {
                break;
            }

            $chunk = \fread($this->output, 8192);

            if ($chunk === false || $chunk === '') {
                $this->ended = \feof($this->output);

                break;
            }

            $this->buffer .= $chunk;
        }

        $keys = [];

        while (($position = \strpos($this->buffer, "\n")) !== false) {
            $line = \substr($this->buffer, 0, $position);
            $this->buffer = \substr($this->buffer, $position + 1);

            if (\preg_match('/^([0-9]+) ([A-Za-z0-9]+)$/', $line, $matches) !== 1) {
                continue;
            }

            $key = $this->decoder->decodeConsoleKey(
                character: (int) $matches[1],
                key: $matches[2],
            );

            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        \fclose($this->output);
        \fclose($this->errors);

        \proc_terminate($this->process);
        \proc_close($this->process);
    }
}
