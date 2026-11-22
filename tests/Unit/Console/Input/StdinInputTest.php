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

namespace Unit\Console\Input;

use Fixture\Console\Input\ChoiceBackedEnum;
use Fixture\Console\Input\ChoiceUnitEnum;
use Fixture\Console\Input\StringableChoice;
use Fixture\Console\Input\UnknownQuestion;
use PHPUnit\Framework\TestCase;
use Support\Console\Input\ScriptedKeyReader;
use Support\Console\Stream\BufferedOutputStream;
use Support\Console\Stream\ScriptedInputStream;
use Tuxxedo\Console\ConsoleException;
use Tuxxedo\Console\Input\ChoiceQuestion;
use Tuxxedo\Console\Input\ConfirmQuestion;
use Tuxxedo\Console\Input\Message\MessageFormatterInterface;
use Tuxxedo\Console\Input\Message\TranslatorMessageFormatter;
use Tuxxedo\Console\Input\Questionnaire;
use Tuxxedo\Console\Input\SecretQuestion;
use Tuxxedo\Console\Input\SecretTheme;
use Tuxxedo\Console\Input\StdinInput;
use Tuxxedo\Console\Input\TextQuestion;
use Tuxxedo\Console\Output\Color;
use Tuxxedo\Console\Output\DecorationMode;
use Tuxxedo\Console\Output\StreamOutput;
use Tuxxedo\Console\Output\Style\Style;
use Tuxxedo\Intl\Config\IntlConfig;
use Tuxxedo\Intl\Loader\FlatFileLoader;
use Tuxxedo\Intl\Locale;
use Tuxxedo\Intl\MissingKeyMode;
use Tuxxedo\Intl\PluralSelector;
use Tuxxedo\Intl\Resolver\StaticLocaleResolver;
use Tuxxedo\Intl\Translator;

class StdinInputTest extends TestCase
{
    private BufferedOutputStream $outputStream;

    protected function setUp(): void
    {
        parent::setUp();

        $this->outputStream = new BufferedOutputStream();
    }

    public function testReadLineDelegatesToStream(): void
    {
        $input = $this->makeInput(
            lines: [
                'hello',
            ],
        );

        self::assertSame(
            'hello',
            $input->readLine(),
        );

        self::assertNull($input->readLine());
    }

    public function testReadAllDrainsStream(): void
    {
        $input = $this->makeInput(
            lines: [
                'one',
                'two',
            ],
        );

        self::assertSame(
            'one' . "\n" . 'two',
            $input->readAll(),
        );
    }

    public function testKeysDelegateToStream(): void
    {
        $reader = new ScriptedKeyReader();
        $input = new StdinInput(
            stream: new ScriptedInputStream(
                isTerminal: true,
                keyReader: $reader,
            ),
            output: $this->makeOutput(),
            messageFormatter: $this->makeMessageFormatter(),
        );

        self::assertSame(
            $reader,
            $input->keys(),
        );
    }

    public function testIsInteractiveReflectsStreamTerminal(): void
    {
        $interactive = new StdinInput(
            stream: new ScriptedInputStream(
                isTerminal: true,
            ),
            output: $this->makeOutput(),
            messageFormatter: $this->makeMessageFormatter(),
        );

        $piped = new StdinInput(
            stream: new ScriptedInputStream(),
            output: $this->makeOutput(),
            messageFormatter: $this->makeMessageFormatter(),
        );

        self::assertTrue($interactive->isInteractive);
        self::assertFalse($piped->isInteractive);
    }

    public function testPromptReturnsTrimmedAnswer(): void
    {
        $input = $this->makeInput(
            lines: [
                '  answer  ',
            ],
        );

        self::assertSame(
            'answer',
            $input->prompt(
                question: 'Name?',
            ),
        );

        self::assertStringContainsString(
            'Name?',
            $this->outputStream->bytes,
        );
    }

    public function testPromptWritesDefaultSuffixWhenDefaultProvided(): void
    {
        $input = $this->makeInput(
            lines: [
                'x',
            ],
        );

        $input->prompt(
            question: 'Name?',
            default: 'alice',
        );

        self::assertStringContainsString(
            '[default: alice]',
            $this->outputStream->bytes,
        );
    }

    public function testPromptReturnsDefaultOnEmptyAnswer(): void
    {
        $input = $this->makeInput(
            lines: [
                '',
            ],
        );

        self::assertSame(
            'fallback',
            $input->prompt(
                question: 'Name?',
                default: 'fallback',
            ),
        );
    }

    public function testPromptReturnsDefaultOnEof(): void
    {
        $input = $this->makeInput(
            lines: [],
        );

        self::assertSame(
            'fallback',
            $input->prompt(
                question: 'Name?',
                default: 'fallback',
            ),
        );
    }

    public function testPromptThrowsOnEmptyAnswerWithoutDefault(): void
    {
        $input = $this->makeInput(
            lines: [
                '',
            ],
        );

        $this->expectException(ConsoleException::class);

        $input->prompt(
            question: 'Name?',
        );
    }

    public function testPromptThrowsOnEofWithoutDefault(): void
    {
        $input = $this->makeInput(
            lines: [],
        );

        $this->expectException(ConsoleException::class);

        $input->prompt(
            question: 'Name?',
        );
    }

    public function testConfirmReturnsTrueForYes(): void
    {
        $input = $this->makeInput(
            lines: [
                'y',
            ],
        );

        self::assertTrue(
            $input->confirm(
                question: 'Sure?',
            ),
        );
    }

    public function testConfirmReturnsFalseForNo(): void
    {
        $input = $this->makeInput(
            lines: [
                'no',
            ],
        );

        self::assertFalse(
            $input->confirm(
                question: 'Sure?',
            ),
        );
    }

    public function testConfirmReturnsDefaultOnEmptyAnswer(): void
    {
        $input = $this->makeInput(
            lines: [
                '',
            ],
        );

        self::assertTrue(
            $input->confirm(
                question: 'Sure?',
                default: true,
            ),
        );
    }

    public function testConfirmReturnsDefaultOnEof(): void
    {
        $input = $this->makeInput(
            lines: [],
        );

        self::assertFalse(
            $input->confirm(
                question: 'Sure?',
            ),
        );
    }

    public function testConfirmWritesIndicatorReflectingDefault(): void
    {
        $input = $this->makeInput(
            lines: [
                'y',
            ],
        );

        $input->confirm(
            question: 'Sure?',
            default: true,
        );

        self::assertStringContainsString(
            '[Y/n]',
            $this->outputStream->bytes,
        );
    }

    public function testConfirmReprompsUntilValidAnswer(): void
    {
        $input = $this->makeInput(
            lines: [
                'maybe',
                'sometimes',
                'yes',
            ],
        );

        self::assertTrue(
            $input->confirm(
                question: 'Sure?',
            ),
        );

        self::assertStringContainsString(
            'Invalid choice',
            $this->outputStream->bytes,
        );
    }

    public function testChooseReturnsSelectedChoice(): void
    {
        $input = $this->makeInput(
            lines: [
                '2',
            ],
        );

        self::assertSame(
            'blue',
            $input->choose(
                question: 'Color?',
                choices: [
                    'red',
                    'blue',
                    'green',
                ],
            ),
        );
    }

    public function testChooseRendersNumberedList(): void
    {
        $input = $this->makeInput(
            lines: [
                '1',
            ],
        );

        $input->choose(
            question: 'Pick',
            choices: [
                'first',
                'second',
            ],
        );

        self::assertStringContainsString(
            '[1] first',
            $this->outputStream->bytes,
        );

        self::assertStringContainsString(
            '[2] second',
            $this->outputStream->bytes,
        );
    }

    public function testChooseReprompsOnNonNumericAnswer(): void
    {
        $input = $this->makeInput(
            lines: [
                'nope',
                '1',
            ],
        );

        self::assertSame(
            'a',
            $input->choose(
                question: 'Pick',
                choices: [
                    'a',
                ],
            ),
        );
        self::assertStringContainsString(
            'Invalid choice',
            $this->outputStream->bytes,
        );
    }

    public function testChooseReprompsOnOutOfRangeSelection(): void
    {
        $input = $this->makeInput(
            lines: [
                '99',
                '1',
            ],
        );

        self::assertSame(
            'only',
            $input->choose(
                question: 'Pick',
                choices: [
                    'only',
                ],
            ),
        );
    }

    public function testChooseReprompsOnEmptyAnswer(): void
    {
        $input = $this->makeInput(
            lines: [
                '',
                '1',
            ],
        );

        self::assertSame(
            'a',
            $input->choose(
                question: 'Pick',
                choices: [
                    'a',
                ],
            ),
        );
    }

    public function testChooseThrowsOnEmptyChoiceList(): void
    {
        $input = $this->makeInput(
            lines: [],
        );

        $this->expectException(ConsoleException::class);

        $input->choose(
            question: 'Pick',
            choices: [],
        );
    }

    public function testChooseThrowsOnEofBeforeSelection(): void
    {
        $input = $this->makeInput(
            lines: [],
        );

        $this->expectException(ConsoleException::class);

        $input->choose(
            question: 'Pick',
            choices: [
                'a',
            ],
        );
    }

    public function testChooseStringifiesBackedEnumChoiceLabel(): void
    {
        $input = $this->makeInput(
            lines: [
                '1',
            ],
        );

        $input->choose(
            question: 'Pick',
            choices: [
                ChoiceBackedEnum::FIRST,
            ],
        );

        self::assertStringContainsString(
            '[1] first-value',
            $this->outputStream->bytes,
        );
    }

    public function testChooseStringifiesUnitEnumChoiceLabel(): void
    {
        $input = $this->makeInput(
            lines: [
                '1',
            ],
        );

        $input->choose(
            question: 'Pick',
            choices: [
                ChoiceUnitEnum::ALPHA,
            ],
        );

        self::assertStringContainsString(
            '[1] ALPHA',
            $this->outputStream->bytes,
        );
    }

    public function testChooseStringifiesIntChoiceViaScalarCast(): void
    {
        $input = $this->makeInput(
            lines: [
                '1',
            ],
        );

        $input->choose(
            question: 'Pick',
            choices: [
                42,
            ],
        );

        self::assertStringContainsString(
            '[1] 42',
            $this->outputStream->bytes,
        );
    }

    public function testChooseStringifiesFloatChoiceViaScalarCast(): void
    {
        $input = $this->makeInput(
            lines: [
                '1',
            ],
        );

        $input->choose(
            question: 'Pick',
            choices: [
                1.5,
            ],
        );

        self::assertStringContainsString(
            '[1] 1.5',
            $this->outputStream->bytes,
        );
    }

    public function testChooseStringifiesBoolChoiceViaScalarCast(): void
    {
        $input = $this->makeInput(
            lines: [
                '1',
            ],
        );

        $input->choose(
            question: 'Pick',
            choices: [
                true,
            ],
        );

        self::assertStringContainsString(
            '[1] 1',
            $this->outputStream->bytes,
        );
    }

    public function testChooseStringifiesStringableChoice(): void
    {
        $input = $this->makeInput(
            lines: [
                '1',
            ],
        );

        $input->choose(
            question: 'Pick',
            choices: [
                new StringableChoice(
                    label: 'my-label',
                ),
            ],
        );

        self::assertStringContainsString(
            '[1] my-label',
            $this->outputStream->bytes,
        );
    }

    public function testChooseFallsBackToDebugTypeForNonStringifiableObject(): void
    {
        $input = $this->makeInput(
            lines: [
                '1',
            ],
        );

        $input->choose(
            question: 'Pick',
            choices: [
                new \stdClass(),
            ],
        );

        self::assertStringContainsString(
            '[1] stdClass',
            $this->outputStream->bytes,
        );
    }

    public function testAskThrowsForUnknownQuestionType(): void
    {
        $input = $this->makeInput(
            lines: [],
        );

        $this->expectException(ConsoleException::class);

        $input->ask(
            new Questionnaire(
                questions: [
                    new UnknownQuestion(),
                ],
            ),
        );
    }

    public function testAskRoutesEachQuestionByType(): void
    {
        $input = $this->makeInput(
            lines: [
                'kalle',
                'y',
                '2',
            ],
        );

        $answers = $input->ask(
            new Questionnaire(
                questions: [
                    new TextQuestion(
                        key: 'name',
                        prompt: 'Name?',
                    ),
                    new ConfirmQuestion(
                        key: 'agree',
                        prompt: 'Agree?',
                    ),
                    new ChoiceQuestion(
                        key: 'color',
                        prompt: 'Color?',
                        choices: [
                            'red',
                            'blue',
                        ],
                    ),
                ],
            ),
        );

        self::assertSame(
            [
                'name' => 'kalle',
                'agree' => true,
                'color' => 'blue',
            ],
            $answers,
        );
    }

    public function testSecretReadsPipedLineVerbatim(): void
    {
        $input = $this->makeInput(
            lines: [
                '  s3cret  ',
            ],
        );

        self::assertSame(
            '  s3cret  ',
            $input->secret(
                question: 'Token?',
            ),
        );

        self::assertSame(
            'Token? ',
            $this->outputStream->bytes,
        );
    }

    public function testSecretThrowsOnEofWhenPiped(): void
    {
        $input = $this->makeInput(
            lines: [],
        );

        $this->expectException(ConsoleException::class);

        $input->secret(
            question: 'Token?',
        );
    }

    public function testSecretThrowsOnEmptyPipedAnswer(): void
    {
        $input = $this->makeInput(
            lines: [
                '',
            ],
        );

        $this->expectException(ConsoleException::class);

        $input->secret(
            question: 'Token?',
        );
    }

    public function testSecretMasksEachCharacterOnTerminal(): void
    {
        $input = $this->makeInput(
            lines: [
                "p\u{e4}ss\n",
            ],
            isTerminal: true,
        );

        self::assertSame(
            "p\u{e4}ss",
            $input->secret(
                question: 'Token?',
            ),
        );

        self::assertSame(
            'Token? ****' . \PHP_EOL,
            $this->outputStream->bytes,
        );
    }

    public function testSecretBackspaceRemovesLastCharacterAndErasesMask(): void
    {
        $input = $this->makeInput(
            lines: [
                "\x7fab\x7fc\x08d\n",
            ],
            isTerminal: true,
        );

        self::assertSame(
            'ad',
            $input->secret(
                question: 'Token?',
            ),
        );

        self::assertSame(
            'Token? **' . "\x08 \x08" . '*' . "\x08 \x08" . '*' . \PHP_EOL,
            $this->outputStream->bytes,
        );
    }

    public function testSecretSkipsControlCharacters(): void
    {
        $input = $this->makeInput(
            lines: [
                "a\x01b\r",
            ],
            isTerminal: true,
        );

        self::assertSame(
            'ab',
            $input->secret(
                question: 'Token?',
            ),
        );
    }

    public function testSecretHiddenThemeWritesNoMask(): void
    {
        $input = $this->makeInput(
            lines: [
                "xy\x7f\n",
            ],
            isTerminal: true,
        );

        self::assertSame(
            'x',
            $input->secret(
                question: 'Token?',
                theme: SecretTheme::hidden(),
            ),
        );

        self::assertSame(
            'Token? ' . \PHP_EOL,
            $this->outputStream->bytes,
        );
    }

    public function testSecretStyledMaskUsesThemeMask(): void
    {
        $input = $this->makeInput(
            lines: [
                "xy\x7f\n",
            ],
            isTerminal: true,
        );

        self::assertSame(
            'x',
            $input->secret(
                question: 'Token?',
                theme: new SecretTheme(
                    mask: "\u{2022}",
                    maskStyle: new Style(
                        foreground: Color::GREEN,
                    ),
                ),
            ),
        );

        self::assertSame(
            "Token? \u{2022}\u{2022}\x08 \x08" . \PHP_EOL,
            $this->outputStream->bytes,
        );
    }

    public function testSecretThrowsOnEmptyAnswerOnTerminal(): void
    {
        $input = $this->makeInput(
            lines: [
                "\n",
            ],
            isTerminal: true,
        );

        $this->expectException(ConsoleException::class);

        $input->secret(
            question: 'Token?',
        );
    }

    public function testSecretThrowsOnEofOnTerminal(): void
    {
        $input = $this->makeInput(
            lines: [],
            isTerminal: true,
        );

        $this->expectException(ConsoleException::class);

        $input->secret(
            question: 'Token?',
        );
    }

    public function testSecretReturnsTypedCharactersWhenInputEndsWithoutEnter(): void
    {
        $input = $this->makeInput(
            lines: [
                'abc',
            ],
            isTerminal: true,
        );

        self::assertSame(
            'abc',
            $input->secret(
                question: 'Token?',
            ),
        );
    }

    public function testAskRoutesSecretQuestion(): void
    {
        $input = $this->makeInput(
            lines: [
                'hunter2',
            ],
        );

        self::assertSame(
            [
                'token' => 'hunter2',
            ],
            $input->ask(
                new Questionnaire(
                    questions: [
                        new SecretQuestion(
                            key: 'token',
                            prompt: 'Token?',
                        ),
                    ],
                ),
            ),
        );
    }

    /**
     * @param list<string> $lines
     */
    private function makeInput(
        array $lines,
        bool $isTerminal = false,
    ): StdinInput {
        return new StdinInput(
            stream: new ScriptedInputStream(
                lines: $lines,
                isTerminal: $isTerminal,
            ),
            output: $this->makeOutput(),
            messageFormatter: $this->makeMessageFormatter(),
        );
    }

    private function makeOutput(): StreamOutput
    {
        return new StreamOutput(
            stream: $this->outputStream,
            decorationMode: DecorationMode::NEVER,
        );
    }

    private function makeMessageFormatter(): MessageFormatterInterface
    {
        $config = new IntlConfig(
            rootDirectory: '/unused',
            defaultLocale: Locale::parse('en-US'),
            missingKeyMode: MissingKeyMode::PASSTHROUGH,
        );

        return new TranslatorMessageFormatter(
            translator: new Translator(
                config: $config,
                loader: new FlatFileLoader(
                    rootDirectory: \dirname(__DIR__, 4) . '/resources/intl',
                ),
                resolver: new StaticLocaleResolver(
                    config: $config,
                ),
                pluralSelector: new PluralSelector(),
            ),
        );
    }
}
