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

namespace Unit\View\Lumi;

use Fixture\View\Lumi\RecordingOptimizer;
use PHPUnit\Framework\TestCase;
use Tuxxedo\View\Lumi\Compiler\CompiledFile;
use Tuxxedo\View\Lumi\Compiler\Compiler;
use Tuxxedo\View\Lumi\Highlight\Highlighter;
use Tuxxedo\View\Lumi\Highlight\Theme\LumiDark;
use Tuxxedo\View\Lumi\Lexer\Lexer;
use Tuxxedo\View\Lumi\LumiEngine;
use Tuxxedo\View\Lumi\LumiException;
use Tuxxedo\View\Lumi\Parser\NodeStreamInterface;
use Tuxxedo\View\Lumi\Parser\Parser;
use Tuxxedo\View\Lumi\Runtime\Introspector\RuntimeIntrospector;
use Tuxxedo\View\Lumi\Runtime\Introspector\RuntimeIntrospectorInterface;

class LumiEngineTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (\is_file($file)) {
                @\unlink($file);
            }
        }

        $this->tempFiles = [];
    }

    private function writeLumiFile(
        string $contents,
        string $extension = '.lumi',
    ): string {
        $base = \str_replace('\\', '/', \sys_get_temp_dir());
        $file = $base . '/tuxxedo_lumi_engine_' . \uniqid('', true) . $extension;

        \file_put_contents($file, $contents);

        $this->tempFiles[] = $file;

        return $file;
    }

    public function testCreateDefaultExposesAllDefaultDependencies(): void
    {
        $engine = LumiEngine::createDefault();

        self::assertInstanceOf(Lexer::class, $engine->lexer);
        self::assertInstanceOf(Parser::class, $engine->parser);
        self::assertInstanceOf(Compiler::class, $engine->compiler);
        self::assertInstanceOf(Highlighter::class, $engine->highlighter);
        self::assertSame(
            \sizeof(LumiEngine::createDefaultOptimizers()),
            \sizeof($engine->compiler->optimizerPipeline->optimizers),
        );
    }

    public function testCreateCustomAcceptsAllProvidedDependenciesWithoutOptimizers(): void
    {
        $lexer = LumiEngine::createDefaultLexer();
        $parser = LumiEngine::createDefaultParser();
        $compiler = LumiEngine::createDefaultCompiler();
        $highlighter = LumiEngine::createDefaultHighlighter();

        $engine = LumiEngine::createCustom(
            lexer: $lexer,
            parser: $parser,
            compiler: $compiler,
            highlighter: $highlighter,
        );

        self::assertSame($lexer, $engine->lexer);
        self::assertSame($parser, $engine->parser);
        self::assertSame($compiler, $engine->compiler);
        self::assertSame($highlighter, $engine->highlighter);
    }

    public function testCreateCustomWithoutCompilerBuildsDefaultCompilerWithMatchingPipeline(): void
    {
        $optimizers = [
            new RecordingOptimizer(),
        ];

        $engine = LumiEngine::createCustom(
            optimizers: $optimizers,
        );

        self::assertSame(
            $optimizers,
            $engine->compiler->optimizerPipeline->optimizers,
        );
    }

    public function testCreateCustomThrowsWhenBothCompilerAndOptimizersProvided(): void
    {
        self::expectException(LumiException::class);

        LumiEngine::createCustom(
            compiler: LumiEngine::createDefaultCompiler(),
            optimizers: [
                new RecordingOptimizer(),
            ],
        );
    }

    public function testCreateCustomThrowsWhenBothCompilerAndIntrospectorProvided(): void
    {
        self::expectException(LumiException::class);

        LumiEngine::createCustom(
            compiler: LumiEngine::createDefaultCompiler(),
            introspector: new RuntimeIntrospector(),
        );
    }

    public function testCreateCustomWithoutCompilerPassesIntrospectorToDefaultCompiler(): void
    {
        $introspector = new RuntimeIntrospector();

        $engine = LumiEngine::createCustom(
            introspector: $introspector,
        );

        self::assertSame($introspector, $engine->compiler->introspector);
    }

    public function testCreateCustomWithoutIntrospectorBuildsEmptyDefaultOnDefaultCompiler(): void
    {
        $engine = LumiEngine::createCustom();

        self::assertInstanceOf(RuntimeIntrospectorInterface::class, $engine->compiler->introspector);
        self::assertFalse($engine->compiler->introspector->hasFunction('anything'));
    }

    public function testCreateCustomFallsBackToDefaultsForOmittedDependencies(): void
    {
        $engine = LumiEngine::createCustom();

        self::assertInstanceOf(Lexer::class, $engine->lexer);
        self::assertInstanceOf(Parser::class, $engine->parser);
        self::assertInstanceOf(Compiler::class, $engine->compiler);
        self::assertInstanceOf(Highlighter::class, $engine->highlighter);
        self::assertNotSame([], $engine->compiler->optimizerPipeline->optimizers);
    }

    public function testCreateCustomAcceptsEmptyOptimizerList(): void
    {
        $engine = LumiEngine::createCustom(
            optimizers: [],
        );

        self::assertSame([], $engine->compiler->optimizerPipeline->optimizers);
    }

    public function testCreateDefaultOptimizersReturnsTwoOptimizers(): void
    {
        $optimizers = LumiEngine::createDefaultOptimizers();

        self::assertCount(2, $optimizers);
    }

    public function testParseByStringReturnsNodeStream(): void
    {
        $engine = LumiEngine::createDefault();

        self::assertInstanceOf(
            NodeStreamInterface::class,
            $engine->parseByString('hello'),
        );
    }

    public function testParseByFileReturnsNodeStream(): void
    {
        $engine = LumiEngine::createDefault();
        $file = $this->writeLumiFile('hello');

        self::assertInstanceOf(
            NodeStreamInterface::class,
            $engine->parseByFile($file),
        );
    }

    public function testCompileStringEmitsPhpPrefixAndSourceContent(): void
    {
        $engine = LumiEngine::createDefault();

        $output = $engine->compileString('hello world');

        self::assertStringStartsWith('<?php declare(strict_types=1); ?>', $output);
        self::assertStringContainsString('hello world', $output);
    }

    public function testCompileFileReturnsCompiledFileWithSourceFile(): void
    {
        $engine = LumiEngine::createDefault();
        $file = $this->writeLumiFile('hello');

        $compiled = $engine->compileFile($file);

        self::assertInstanceOf(CompiledFile::class, $compiled);
        self::assertSame($file, $compiled->sourceFile);
        self::assertStringContainsString('hello', $compiled->sourceCode);
    }

    public function testCompileFileAcceptsOtherExtensions(): void
    {
        $engine = LumiEngine::createDefault();
        $file = $this->writeLumiFile('hello', '.tpl');

        $compiled = $engine->compileFile($file);

        self::assertSame($file, $compiled->sourceFile);
        self::assertStringContainsString('hello', $compiled->sourceCode);
    }

    public function testCompileStringRunsOptimizersAtLeastOnce(): void
    {
        $optimizer = new RecordingOptimizer();

        $engine = LumiEngine::createCustom(
            optimizers: [
                $optimizer,
            ],
        );

        $engine->compileString('hello');

        self::assertSame(1, $optimizer->callCount);
    }

    public function testCompileStringLoopsOptimizerUntilNoChange(): void
    {
        $optimizer = new RecordingOptimizer(
            changeCount: 2,
        );

        $engine = LumiEngine::createCustom(
            optimizers: [
                $optimizer,
            ],
        );

        $engine->compileString('hello');

        self::assertSame(3, $optimizer->callCount);
    }

    public function testCompileFileLoopsOptimizerUntilNoChange(): void
    {
        $optimizer = new RecordingOptimizer(
            changeCount: 1,
        );

        $engine = LumiEngine::createCustom(
            optimizers: [
                $optimizer,
            ],
        );

        $file = $this->writeLumiFile('hello');

        $engine->compileFile($file);

        self::assertSame(2, $optimizer->callCount);
    }

    public function testCompileStringSkipsOptimizerLoopWhenNoOptimizersConfigured(): void
    {
        $engine = LumiEngine::createCustom(
            optimizers: [],
        );

        $output = $engine->compileString('hello');

        self::assertStringContainsString('hello', $output);
    }

    public function testHighlightStringReturnsHtmlOutput(): void
    {
        $engine = LumiEngine::createDefault();

        $output = $engine->highlightString(
            source: 'hello',
            theme: new LumiDark(),
        );

        self::assertStringContainsString('hello', $output);
        self::assertStringContainsString('<span', $output);
    }

    public function testHighlightFileReturnsHtmlOutput(): void
    {
        $engine = LumiEngine::createDefault();
        $file = $this->writeLumiFile('hello');

        $output = $engine->highlightFile(
            file: $file,
            theme: new LumiDark(),
        );

        self::assertStringContainsString('hello', $output);
        self::assertStringContainsString('<span', $output);
    }

    public function testHighlightStringResolvesThemeByIdentifier(): void
    {
        $engine = LumiEngine::createDefault();

        $output = $engine->highlightString(
            source: 'hello',
            theme: 'dark',
        );

        self::assertStringContainsString('<span', $output);
    }

}
