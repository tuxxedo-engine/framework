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

namespace Tuxxedo\View\Lumi;

use Tuxxedo\View\Lumi\Runtime\LoaderInterface;
use Tuxxedo\View\Lumi\Runtime\RuntimeInterface;
use Tuxxedo\View\ViewException;
use Tuxxedo\View\ViewInterface;

class LumiViewRender implements LumiViewRenderInterface
{
    private const int FATAL_ERRORS = \E_ERROR | \E_PARSE | \E_CORE_ERROR | \E_COMPILE_ERROR | \E_USER_ERROR | \E_RECOVERABLE_ERROR;

    /**
     * @var \Closure(string, mixed[]): string
     */
    private \Closure $renderFrame;

    public function __construct(
        public readonly LoaderInterface $loader,
        public readonly RuntimeInterface $runtime,
        public readonly bool $alwaysCompile = false,
        bool $disableErrorReporting = true,
    ) {
        $this->runtime->renderer($this);

        if ($disableErrorReporting) {
            $this->renderFrame = function (string $__lumiViewFileName, array $__lumiVariables): string {
                $__lumiBufferLevel = \ob_get_level();

                \ob_start();

                $__lumiErrorReporting = \error_reporting(\error_reporting() & self::FATAL_ERRORS);

                try {
                    require $__lumiViewFileName;
                } catch (\Throwable $__lumiException) {
                    while (\ob_get_level() > $__lumiBufferLevel) {
                        \ob_end_clean();
                    }

                    throw $__lumiException;
                } finally {
                    \error_reporting($__lumiErrorReporting);
                }

                return !\is_bool($body = \ob_get_clean()) ? $body : '';
            };
        } else {
            $this->renderFrame = function (string $__lumiViewFileName, array $__lumiVariables): string {
                $__lumiBufferLevel = \ob_get_level();

                \ob_start();

                try {
                    require $__lumiViewFileName;
                } catch (\Throwable $__lumiException) {
                    while (\ob_get_level() > $__lumiBufferLevel) {
                        \ob_end_clean();
                    }

                    throw $__lumiException;
                }

                return !\is_bool($body = \ob_get_clean()) ? $body : '';
            };
        }
    }

    public function getViewFileName(
        string $view,
    ): string {
        return $this->loader->getViewFileName($view);
    }

    public function viewExists(
        string $view,
    ): bool {
        return $this->loader->exists($view);
    }

    public function render(
        ViewInterface $view,
        ?array $directives = null,
        ?array $blocks = null,
    ): string {
        if (!$this->loader->exists($view->name)) {
            throw ViewException::fromViewNotFound(
                view: $view->name,
            );
        }

        $this->runtime->pushState(
            directives: $directives,
            blocks: $blocks,
        );

        try {
            return $this->renderFrame->bindTo($this->runtime)(
                $this->getCompiledViewFileName($view->name),
                $view->scope,
            );
        } catch (ViewException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw ViewException::fromViewRenderException(
                exception: $exception,
            );
        } finally {
            $this->runtime->popState();
        }
    }

    private function getCompiledViewFileName(
        string $view,
    ): string {
        $viewFileName = $this->loader->getViewFileName($view);
        $compiledFileName = $this->loader->getCachedFileName($view);

        if ($this->alwaysCompile || !$this->loader->isCached($view)) {
            $directory = \dirname($compiledFileName);

            if (!\is_dir($directory)) {
                \mkdir($directory, 0755, true);
            }

            $this->runtime->engine->compileFile($viewFileName)->save($compiledFileName);
        }

        return $compiledFileName;
    }
}
