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

namespace Tuxxedo\Console;

use Tuxxedo\Console\Input\Message\MessageFormatterInterface;
use Tuxxedo\Console\Output\ConsoleOutputInterface;
use Tuxxedo\Exception;

class ConsoleException extends Exception implements ExitCodeInterface, ExitCodeExceptionInterface
{
    public readonly ExitCode $exitCode;

    public function __construct(
        ExitCode $exitCode = ExitCode::FAILURE,
        ?string $message = null,
        ?\Throwable $previous = null,
    ) {
        $this->exitCode = $exitCode;

        parent::__construct(
            message: $message ?? $exitCode->description(),
            previous: $previous,
        );
    }

    public function handleAsError(
        ConsoleOutputInterface $output,
    ): ExitCode {
        $output->stderr->line($this->getMessage());

        return $this->exitCode;
    }

    public static function fromStreamNotOpen(): self
    {
        return new self(
            exitCode: ExitCode::IO_ERROR,
            message: 'Console stream is not open',
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromStreamReadFailure(
        ?\Throwable $previous = null,
    ): self {
        return new self(
            exitCode: ExitCode::IO_ERROR,
            message: 'Failed to read from console stream',
            previous: $previous,
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromStreamWriteFailure(
        ?\Throwable $previous = null,
    ): self {
        return new self(
            exitCode: ExitCode::IO_ERROR,
            message: 'Failed to write to console stream',
            previous: $previous,
        );
    }

    public static function fromEmptyCommandName(): self
    {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: 'Command name must not be empty',
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromCommandNameParseFailure(): self
    {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: 'Failed to parse command name',
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromInvalidCommandReturnType(
        string $className,
        string $methodName,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Command %s::%s must return void or ExitCode',
                $className,
                $methodName,
            ),
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromMissingCommandParameterType(
        string $className,
        string $methodName,
        string $parameterName,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Command %s::%s parameter $%s must declare a type',
                $className,
                $methodName,
                $parameterName,
            ),
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromConflictingCommandParameterAttributes(
        string $className,
        string $methodName,
        string $parameterName,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Command %s::%s parameter $%s carries more than one binding attribute',
                $className,
                $methodName,
                $parameterName,
            ),
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromRepeatableOptionMustBeVariadic(
        string $className,
        string $methodName,
        string $parameterName,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Command %s::%s parameter $%s uses a repeatable option and must be declared variadic (type ...$%s)',
                $className,
                $methodName,
                $parameterName,
                $parameterName,
            ),
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromNonRepeatableOptionMustNotBeVariadic(
        string $className,
        string $methodName,
        string $parameterName,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Command %s::%s parameter $%s is a single-value option and must not be declared variadic; use RepeatableOption instead',
                $className,
                $methodName,
                $parameterName,
            ),
        );
    }

    /**
     * @param list<string> $path
     */
    public static function fromDuplicateCommandPath(
        array $path,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Command "%s" is defined more than once',
                \join(' ', $path),
            ),
        );
    }

    public static function fromUnknownOption(
        string $name,
    ): self {
        return new self(
            exitCode: ExitCode::USAGE,
            message: \sprintf(
                'Unknown option "%s"',
                $name,
            ),
        );
    }

    public static function fromMissingOptionValue(
        string $name,
    ): self {
        return new self(
            exitCode: ExitCode::USAGE,
            message: \sprintf(
                'Option "%s" requires a value',
                $name,
            ),
        );
    }

    public static function fromDuplicateOption(
        string $name,
    ): self {
        return new self(
            exitCode: ExitCode::USAGE,
            message: \sprintf(
                'Option "%s" was provided more than once',
                $name,
            ),
        );
    }

    public static function fromFlagWithValue(
        string $name,
    ): self {
        return new self(
            exitCode: ExitCode::USAGE,
            message: \sprintf(
                'Flag "%s" does not take a value',
                $name,
            ),
        );
    }

    public static function fromMissingCommandArgument(
        string $argumentName,
    ): self {
        return new self(
            exitCode: ExitCode::USAGE,
            message: \sprintf(
                'Missing required argument "%s"',
                $argumentName,
            ),
        );
    }

    public static function fromMissingRequiredOption(
        string $optionName,
    ): self {
        return new self(
            exitCode: ExitCode::USAGE,
            message: \sprintf(
                'Missing required option "%s"',
                $optionName,
            ),
        );
    }

    public static function fromInvalidCommandArgumentValue(
        string $parameterName,
        string $typeName,
        string $rawValue,
    ): self {
        return new self(
            exitCode: ExitCode::DATA_ERROR,
            message: \sprintf(
                'Value "%s" is not valid for parameter $%s of type "%s"',
                $rawValue,
                $parameterName,
                $typeName,
            ),
        );
    }

    public static function fromUnsupportedCommandParameterType(
        string $parameterName,
        string $typeName,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Parameter $%s has unsupported type "%s"',
                $parameterName,
                $typeName,
            ),
        );
    }

    public static function fromNoCommandGiven(): self
    {
        return new self(
            exitCode: ExitCode::USAGE,
            message: 'No command given',
        );
    }

    /**
     * @param list<string> $argv
     */
    public static function fromUnrecognizedCommand(
        array $argv,
    ): self {
        return new self(
            exitCode: ExitCode::COMMAND_NOT_FOUND,
            message: \sprintf(
                'Unrecognized command "%s"',
                \join(' ', $argv),
            ),
        );
    }

    /**
     * @param list<string> $argv
     */
    public static function fromUnrecognizedCommandWithSuggestion(
        array $argv,
        string $suggestion,
    ): self {
        return new self(
            exitCode: ExitCode::COMMAND_NOT_FOUND,
            message: \sprintf(
                'Unrecognized command "%s". Did you mean "%s"?',
                \join(' ', $argv),
                $suggestion,
            ),
        );
    }

    public static function fromDiscoveryDirectoryNotFound(
        string $directory,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Command discovery directory "%s" does not exist',
                $directory,
            ),
            previous: $previous,
        );
    }

    public static function fromMultipleDefaultCommands(): self
    {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: 'Only one default command may be registered',
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromConflictingCommandKind(
        string $className,
        string $methodName,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Command %s::%s carries both #[Command] and #[DefaultCommand] attributes',
                $className,
                $methodName,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromEmptyFrameSequence(): self
    {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: 'FrameSequence must contain at least one frame',
        );
    }

    public static function fromEofOnRequiredInput(
        MessageFormatterInterface $formatter,
    ): self {
        return new self(
            exitCode: ExitCode::IO_ERROR,
            message: $formatter->forEofOnRequiredInput(),
        );
    }

    public static function fromEmptyAnswerNotAllowed(
        MessageFormatterInterface $formatter,
    ): self {
        return new self(
            exitCode: ExitCode::USAGE,
            message: $formatter->forEmptyAnswerNotAllowed(),
        );
    }

    public static function fromHiddenInputUnavailable(): self
    {
        return new self(
            exitCode: ExitCode::IO_ERROR,
            message: 'Hidden input is not available on this terminal',
        );
    }

    public static function fromKeyInputUnavailable(): self
    {
        return new self(
            exitCode: ExitCode::IO_ERROR,
            message: 'Key input is not available on this terminal',
        );
    }

    public static function fromEmptyChoiceList(): self
    {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: 'Choice list must contain at least one option',
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromUnknownQuestionType(
        string $className,
    ): self {
        return new self(
            exitCode: ExitCode::CONFIG_ERROR,
            message: \sprintf(
                'Unknown question type "%s"; supported types are TextQuestion, ConfirmQuestion, ChoiceQuestion',
                $className,
            ),
        );
    }
}
