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

namespace Tuxxedo\Console\Output;

use Tuxxedo\Console\Output\Style\Style;

class ProgressBar implements ProgressBarInterface
{
    private const float REDRAW_THROTTLE_SECONDS = 0.03;
    private const int NON_INTERACTIVE_MILESTONE_PERCENT = 25;

    private int $current = 0;
    private float $lastDrawTime = 0;
    private int $lastMilestone = -1;

    private string $message = '';

    private readonly ProgressBarThemeInterface $theme;
    private readonly ?int $columns;

    public function __construct(
        private readonly OutputInterface $output,
        private readonly int $total,
        ?ProgressBarThemeInterface $theme = null,
    ) {
        $this->theme = $theme ?? ProgressBarTheme::default();
        $this->columns = $output->isInteractive
            ? $output->terminalSize()?->columns
            : null;

        $this->draw();
    }

    /**
     * @template TKey
     * @template TValue
     *
     * @param array<TKey, TValue> $items
     *
     * @return \Generator<TKey, TValue>
     */
    public function iterate(
        array $items,
    ): \Generator {
        try {
            foreach ($items as $key => $item) {
                yield $key => $item;

                $this->advance();
            }
        } finally {
            $this->finish();
        }
    }

    public function advance(
        int $steps = 1,
    ): void {
        $this->current = \min($this->current + $steps, $this->total);

        if ($this->output->isInteractive) {
            $now = \microtime(true);

            if ($now - $this->lastDrawTime < self::REDRAW_THROTTLE_SECONDS && $this->current < $this->total) {
                return;
            }

            $this->lastDrawTime = $now;

            $this->draw();

            return;
        }

        $percent = $this->currentPercent();
        $milestone = \intdiv($percent, self::NON_INTERACTIVE_MILESTONE_PERCENT) * self::NON_INTERACTIVE_MILESTONE_PERCENT;

        if ($milestone > $this->lastMilestone) {
            $this->lastMilestone = $milestone;

            $this->draw();
        }
    }

    public function setMessage(
        string $message,
    ): void {
        $this->message = $message;

        if ($this->output->isInteractive) {
            $this->draw();
        }
    }

    public function finish(): void
    {
        $this->current = $this->total;

        $this->draw();
        $this->output->line();
    }

    private function currentPercent(): int
    {
        return $this->total > 0
            ? (int) (($this->current / $this->total) * 100)
            : 100;
    }

    private function draw(): void
    {
        $percent = $this->currentPercent();
        $filled = (int) (($percent / 100) * $this->theme->width);
        $showHead = $filled < $this->theme->width && $this->theme->head !== '';
        $headWidth = $showHead
            ? 1
            : 0;

        $filledBytes = \str_repeat($this->theme->filledSegment, $filled) . ($showHead
            ? $this->theme->head
            : '');

        $emptyBytes = \str_repeat(
            $this->theme->emptySegment,
            \max(0, $this->theme->width - $filled - $headWidth),
        );

        $percentageBytes = \sprintf(' %3d%%', $percent);
        $message = $this->message !== ''
            ? $this->fitMessage(
                usedWidth: \mb_strwidth($this->theme->leadingCap . $filledBytes . $emptyBytes . $this->theme->trailingCap . $percentageBytes),
            )
            : '';

        if ($this->output->isInteractive) {
            $this->output->write("\r\033[2K");
        }

        $this->writePart(
            bytes: $this->theme->leadingCap,
            style: $this->theme->capStyle,
        );

        $this->writePart(
            bytes: $filledBytes,
            style: $this->theme->filledStyle,
        );

        $this->writePart(
            bytes: $emptyBytes,
            style: $this->theme->emptyStyle,
        );

        $this->writePart(
            bytes: $this->theme->trailingCap,
            style: $this->theme->capStyle,
        );

        $this->writePart(
            bytes: $percentageBytes,
            style: $this->theme->percentageStyle,
        );

        if ($message !== '') {
            $this->writePart(
                bytes: ' ' . $message,
                style: $this->theme->messageStyle,
            );
        }

        if (!$this->output->isInteractive) {
            $this->output->line();
        }
    }

    private function fitMessage(
        int $usedWidth,
    ): string {
        if ($this->columns === null) {
            return $this->message;
        }

        $available = $this->columns - $usedWidth - 2;

        return $available > 0
            ? \mb_strimwidth($this->message, 0, $available)
            : '';
    }

    private function writePart(
        string $bytes,
        ?Style $style,
    ): void {
        if ($style === null) {
            $this->output->write($bytes);

            return;
        }

        $this->output->styled($bytes, $style);
    }
}
