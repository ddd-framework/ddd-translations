<?php

declare(strict_types=1);

namespace DDD\Domain\Common\Entities\AppTranslations\Maintenance;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The placeholders of a UI text, read as an ICU message: `%name%` anywhere, the arguments `{name}`,
 * `{name, number}`, `{name, plural|select|selectordinal, …}` (as `{name}`), `#` inside a plural or selectordinal
 * branch, and the arguments nested in branches. The words of a branch (`one {column}`) are text, never a
 * placeholder. Quoting follows ICU: `''` is an apostrophe, `'{…}'` is literal text.
 *
 * A text that is no valid ICU message (a `{` never closed, a `}` without `{`, a branch without its `{…}`) gets
 * {@see self::$syntaxProblem}; its {@see self::$placeholders} are then the `%name%` and `{name}` matches of
 * {@see self::PERCENT_PLACEHOLDER_PATTERN} and {@see self::BRACE_PLACEHOLDER_PATTERN} (the reading before ICU).
 */
class AppTranslationPlaceholders extends ValueObject
{
    /** @var string Placeholders of the form `%name%` */
    public const string PERCENT_PLACEHOLDER_PATTERN = '/%([A-Za-z_]\w*)%/';

    /** @var string Placeholders of the form `{name}` */
    public const string BRACE_PLACEHOLDER_PATTERN = '/\{([A-Za-z_]\w*)\}/';

    /** @var string The name of an ICU argument */
    public const string ARGUMENT_NAME_PATTERN = '/\G(?:[A-Za-z_][\w.\-]*|\d+)/';

    /** @var string The selector of an ICU branch (`one`, `other`, `=2`, `male`) */
    public const string BRANCH_SELECTOR_PATTERN = '/\G(?:=\d+|[A-Za-z_][\w\-]*)/';

    /** @var string[] The argument types whose style holds branches */
    public const array BRANCHING_ARGUMENT_TYPES = ['plural', 'select', 'selectordinal'];

    /** @var string[] The branching types in whose branches `#` stands for the number */
    public const array NUMBER_SIGN_ARGUMENT_TYPES = ['plural', 'selectordinal'];

    /** @var string The placeholder `#` of a plural branch */
    public const string NUMBER_SIGN_PLACEHOLDER = '#';

    /** @var int How deep branches may nest */
    public const int MAX_NESTING_DEPTH = 20;

    /** @var string[] The placeholders, each once, as written (`%name%`, `{name}`, `#`) */
    public array $placeholders = [];

    /** @var string|null Why the text is no valid ICU message, or null */
    public ?string $syntaxProblem = null;

    /** @var string The text being read */
    protected string $parsedText = '';

    /** @var int The byte the reading stands at */
    protected int $parsePosition = 0;

    /** @var string[] The arguments and `#` read so far */
    protected array $readIcuPlaceholders = [];

    /**
     * @param string $text
     * @return static The placeholders of $text and, for a text that is no valid ICU message, why
     */
    public static function fromText(string $text): static
    {
        $appTranslationPlaceholders = new static();
        $appTranslationPlaceholders->readText($text);
        return $appTranslationPlaceholders;
    }

    /**
     * @param string $text
     * @return string[] The `%name%` and `{name}` matches of a text, each once, as written (no ICU reading)
     */
    public static function extractPlaceholdersByPattern(string $text): array
    {
        $placeholders = [];
        foreach ([static::PERCENT_PLACEHOLDER_PATTERN, static::BRACE_PLACEHOLDER_PATTERN] as $placeholderPattern) {
            if (preg_match_all($placeholderPattern, $text, $matches)) {
                array_push($placeholders, ...$matches[0]);
            }
        }
        return array_values(array_unique($placeholders));
    }

    /**
     * @return bool Whether the text is a valid ICU message
     */
    public function isValidMessage(): bool
    {
        return $this->syntaxProblem === null;
    }

    /**
     * @param AppTranslationPlaceholders $otherPlaceholders
     * @return string[] The placeholders of this text that $otherPlaceholders lacks
     */
    public function getPlaceholdersMissingIn(AppTranslationPlaceholders $otherPlaceholders): array
    {
        return array_values(array_diff($this->placeholders, $otherPlaceholders->placeholders));
    }

    /**
     * Reads $text into $placeholders and $syntaxProblem.
     *
     * @param string $text
     * @return void
     */
    protected function readText(string $text): void
    {
        $this->parsedText = $text;
        $this->parsePosition = 0;
        $this->placeholders = [];
        $this->syntaxProblem = null;
        $this->readIcuPlaceholders = [];
        $this->readMessage(0, false, false);
        if ($this->syntaxProblem !== null) {
            $this->placeholders = static::extractPlaceholdersByPattern($text);
        } else {
            $percentPlaceholders = preg_match_all(static::PERCENT_PLACEHOLDER_PATTERN, $text, $matches) ? $matches[0] : [];
            $this->placeholders = array_values(array_unique([...$percentPlaceholders, ...$this->readIcuPlaceholders]));
        }
        $this->parsedText = '';
        $this->readIcuPlaceholders = [];
        $this->parsePosition = 0;
    }

    /**
     * Reads message text up to the end of the text or, inside a branch, up to its closing `}` (consumed).
     *
     * @param int $nestingDepth
     * @param bool $isInsideNumberBranch Whether `#` stands for the number here
     * @param bool $isInsideBranch
     * @return void
     */
    protected function readMessage(int $nestingDepth, bool $isInsideNumberBranch, bool $isInsideBranch): void
    {
        $textLength = strlen($this->parsedText);
        while ($this->parsePosition < $textLength) {
            $character = $this->parsedText[$this->parsePosition];
            if ($character === "'") {
                $this->skipApostrophe($isInsideNumberBranch);
                continue;
            }
            if ($character === '#' && $isInsideNumberBranch) {
                $this->readIcuPlaceholders[] = static::NUMBER_SIGN_PLACEHOLDER;
                $this->parsePosition++;
                continue;
            }
            if ($character === '}') {
                if ($isInsideBranch) {
                    $this->parsePosition++;
                    return;
                }
                $this->syntaxProblem = 'a `}` at character ' . ($this->parsePosition + 1) . ' closes no `{`';
                return;
            }
            if ($character === '{') {
                $this->parsePosition++;
                $this->readArgument($nestingDepth, $isInsideNumberBranch);
                if ($this->syntaxProblem !== null) {
                    return;
                }
                continue;
            }
            $this->parsePosition++;
        }
        if ($isInsideBranch) {
            $this->syntaxProblem = 'a branch text opened with `{` is never closed with `}`';
        }
    }

    /**
     * Skips an apostrophe: `''` is one apostrophe; before `{`, `}` (or `#` in a plural branch) it starts quoted
     * text up to the next single apostrophe (or the end); any other apostrophe is plain text.
     *
     * @param bool $isInsideNumberBranch
     * @return void
     */
    protected function skipApostrophe(bool $isInsideNumberBranch): void
    {
        $nextCharacter = $this->parsedText[$this->parsePosition + 1] ?? '';
        if ($nextCharacter === "'") {
            $this->parsePosition += 2;
            return;
        }
        if ($nextCharacter !== '{' && $nextCharacter !== '}' && !($nextCharacter === '#' && $isInsideNumberBranch)) {
            $this->parsePosition++;
            return;
        }
        $textLength = strlen($this->parsedText);
        $this->parsePosition += 2;
        while ($this->parsePosition < $textLength) {
            if ($this->parsedText[$this->parsePosition] === "'") {
                if (($this->parsedText[$this->parsePosition + 1] ?? '') === "'") {
                    $this->parsePosition += 2;
                    continue;
                }
                $this->parsePosition++;
                return;
            }
            $this->parsePosition++;
        }
    }

    /**
     * Reads an argument after its `{` up to its closing `}` (consumed).
     *
     * @param int $nestingDepth
     * @param bool $isInsideNumberBranch
     * @return void
     */
    protected function readArgument(int $nestingDepth, bool $isInsideNumberBranch): void
    {
        $argumentStartCharacter = $this->parsePosition;
        $this->skipWhitespace();
        if (!preg_match(static::ARGUMENT_NAME_PATTERN, $this->parsedText, $nameMatch, 0, $this->parsePosition)) {
            $this->syntaxProblem = 'the `{` at character ' . $argumentStartCharacter . ' is followed by no argument name'
                . ' (a literal brace is written `\'{\'`)';
            return;
        }
        $argumentName = $nameMatch[0];
        $this->parsePosition += strlen($argumentName);
        $this->skipWhitespace();
        $character = $this->parsedText[$this->parsePosition] ?? '';
        if ($character === '}') {
            $this->parsePosition++;
            $this->readIcuPlaceholders[] = '{' . $argumentName . '}';
            return;
        }
        if ($character !== ',') {
            $this->syntaxProblem = $character === ''
                ? 'the argument {' . $argumentName . '} is never closed with `}`'
                : 'the argument {' . $argumentName . '} has `' . $character . '` where `}` or `,` belongs';
            return;
        }
        $this->parsePosition++;
        $this->skipWhitespace();
        if (!preg_match('/\G[A-Za-z]+/', $this->parsedText, $typeMatch, 0, $this->parsePosition)) {
            $this->syntaxProblem = 'the argument {' . $argumentName . '} has no type after its `,`';
            return;
        }
        $argumentType = strtolower($typeMatch[0]);
        $this->parsePosition += strlen($typeMatch[0]);
        $this->readIcuPlaceholders[] = '{' . $argumentName . '}';
        $this->skipWhitespace();
        $character = $this->parsedText[$this->parsePosition] ?? '';
        if ($character === '}') {
            $this->parsePosition++;
            if (in_array($argumentType, static::BRANCHING_ARGUMENT_TYPES, true)) {
                $this->syntaxProblem = 'the ' . $argumentType . ' block of {' . $argumentName . '} has no branches';
            }
            return;
        }
        if ($character !== ',') {
            $this->syntaxProblem = $character === ''
                ? 'the argument {' . $argumentName . '} is never closed with `}`'
                : 'the argument {' . $argumentName . '} has `' . $character . '` after its type where `}` or `,` belongs';
            return;
        }
        $this->parsePosition++;
        if (in_array($argumentType, static::BRANCHING_ARGUMENT_TYPES, true)) {
            $this->readBranches($argumentName, $argumentType, $nestingDepth, $isInsideNumberBranch);
            return;
        }
        $this->skipArgumentStyle($argumentName);
    }

    /**
     * Reads the branches of a plural, select or selectordinal block up to its closing `}` (consumed).
     *
     * @param string $argumentName
     * @param string $argumentType
     * @param int $nestingDepth
     * @param bool $isInsideNumberBranch
     * @return void
     */
    protected function readBranches(string $argumentName, string $argumentType, int $nestingDepth, bool $isInsideNumberBranch): void
    {
        $blockName = 'the ' . $argumentType . ' block of {' . $argumentName . '}';
        if ($nestingDepth >= static::MAX_NESTING_DEPTH) {
            $this->syntaxProblem = $blockName . ' nests deeper than ' . static::MAX_NESTING_DEPTH . ' levels';
            return;
        }
        $branchesAreNumberBranches = in_array($argumentType, static::NUMBER_SIGN_ARGUMENT_TYPES, true) || $isInsideNumberBranch;
        $this->skipWhitespace();
        if ($argumentType !== 'select' && preg_match('/\Goffset\s*:\s*\d+/', $this->parsedText, $offsetMatch, 0, $this->parsePosition)) {
            $this->parsePosition += strlen($offsetMatch[0]);
        }
        $branchCount = 0;
        while (true) {
            $this->skipWhitespace();
            $character = $this->parsedText[$this->parsePosition] ?? '';
            if ($character === '') {
                $this->syntaxProblem = $blockName . ' is never closed with `}`';
                return;
            }
            if ($character === '}') {
                $this->parsePosition++;
                if ($branchCount === 0) {
                    $this->syntaxProblem = $blockName . ' has no branches';
                }
                return;
            }
            if (!preg_match(static::BRANCH_SELECTOR_PATTERN, $this->parsedText, $selectorMatch, 0, $this->parsePosition)) {
                $this->syntaxProblem = $blockName . ' has `' . $character . '` where a branch selector (`one`, `other`, `=2`) belongs';
                return;
            }
            $branchSelector = $selectorMatch[0];
            $this->parsePosition += strlen($branchSelector);
            $this->skipWhitespace();
            if (($this->parsedText[$this->parsePosition] ?? '') !== '{') {
                $this->syntaxProblem = 'the branch `' . $branchSelector . '` of ' . $blockName . ' has no `{…}` text';
                return;
            }
            $this->parsePosition++;
            $this->readMessage($nestingDepth + 1, $branchesAreNumberBranches, true);
            if ($this->syntaxProblem !== null) {
                if (str_starts_with($this->syntaxProblem, 'a branch text opened')) {
                    $this->syntaxProblem = 'the branch `' . $branchSelector . '` of ' . $blockName . ' is never closed with `}`';
                }
                return;
            }
            $branchCount++;
        }
    }

    /**
     * Skips the style of a number, date, time or other argument up to the argument's closing `}` (consumed).
     *
     * @param string $argumentName
     * @return void
     */
    protected function skipArgumentStyle(string $argumentName): void
    {
        $textLength = strlen($this->parsedText);
        $openBraces = 0;
        while ($this->parsePosition < $textLength) {
            $character = $this->parsedText[$this->parsePosition];
            if ($character === "'") {
                $this->skipApostrophe(false);
                continue;
            }
            $this->parsePosition++;
            if ($character === '{') {
                $openBraces++;
            } elseif ($character === '}') {
                if ($openBraces === 0) {
                    return;
                }
                $openBraces--;
            }
        }
        $this->syntaxProblem = 'the argument {' . $argumentName . '} is never closed with `}`';
    }

    /**
     * @return void
     */
    protected function skipWhitespace(): void
    {
        $textLength = strlen($this->parsedText);
        while ($this->parsePosition < $textLength && ctype_space($this->parsedText[$this->parsePosition])) {
            $this->parsePosition++;
        }
    }
}
