<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\I18n;

use InvalidArgumentException;

/**
 * Evaluates gettext plural expressions such as
 * "nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);"
 * with a small parser — never eval().
 */
class PluralForms
{
    /** Common languages, for files that don't state their plural rule. */
    public const KNOWN = [
        'ja' => 'nplurals=1; plural=0;', 'zh' => 'nplurals=1; plural=0;', 'ko' => 'nplurals=1; plural=0;', 'vi' => 'nplurals=1; plural=0;',
        'th' => 'nplurals=1; plural=0;', 'id' => 'nplurals=1; plural=0;', 'ms' => 'nplurals=1; plural=0;',
        'fil' => 'nplurals=2; plural=(n > 1);', 'tl' => 'nplurals=2; plural=(n > 1);', 'fr' => 'nplurals=2; plural=(n > 1);', 'pt_BR' => 'nplurals=2; plural=(n > 1);',
        'ru' => 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);',
        'uk' => 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);',
        'pl' => 'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);',
        'cs' => 'nplurals=3; plural=(n==1) ? 0 : (n>=2 && n<=4) ? 1 : 2;',
        'ar' => 'nplurals=6; plural=(n==0 ? 0 : n==1 ? 1 : n==2 ? 2 : n%100>=3 && n%100<=10 ? 3 : n%100>=11 ? 4 : 5);',
    ];

    public const DEFAULT = 'nplurals=2; plural=(n != 1);';

    protected array $tokens = [];

    protected int $pos = 0;

    public readonly int $count;

    protected string $expression;

    public function __construct(string $header)
    {
        if (! preg_match('/nplurals\s*=\s*(\d+)/', $header, $m) || ! preg_match('/plural\s*=\s*([^;]+);?/', $header, $p)) {
            throw new InvalidArgumentException("Invalid Plural-Forms: {$header}");
        }
        $this->count = max(1, (int) $m[1]);
        $this->expression = trim($p[1]);
        $this->tokens = $this->tokenize($this->expression);
    }

    public static function forLocale(string $locale, ?string $header = null): static
    {
        if ($header) {
            try {
                return new static($header);
            } catch (InvalidArgumentException) {
            }
        }
        $lang = strtolower(explode('_', $locale)[0]);

        return new static(self::KNOWN[$locale] ?? self::KNOWN[$lang] ?? self::DEFAULT);
    }

    /** Index of the plural form to use for $n. */
    public function index(int $n): int
    {
        $this->pos = 0;
        $value = (int) $this->ternary($n);

        return max(0, min($this->count - 1, $value));
    }

    public function expression(): string
    {
        return $this->expression;
    }

    /* ------------------------------------------------------------ parser */

    protected function tokenize(string $expr): array
    {
        preg_match_all('/\d+|n|&&|\|\||==|!=|<=|>=|[<>?:!%*\/+\-()]|\S/', $expr, $m);
        foreach ($m[0] as $t) {
            if (! preg_match('/^(\d+|n|&&|\|\||==|!=|<=|>=|[<>?:!%*\/+\-()])$/', $t)) {
                throw new InvalidArgumentException("Unsupported plural expression: {$expr}");
            }
        }

        return $m[0];
    }

    protected function peek(): ?string
    {
        return $this->tokens[$this->pos] ?? null;
    }

    protected function take(?string $expect = null): string
    {
        $t = $this->tokens[$this->pos++] ?? throw new InvalidArgumentException('Unexpected end of plural expression.');
        if ($expect !== null && $t !== $expect) {
            throw new InvalidArgumentException("Expected {$expect} in plural expression.");
        }

        return $t;
    }

    protected function ternary(int $n): int|bool
    {
        $cond = $this->binary($n, 0);
        if ($this->peek() === '?') {
            $this->take();
            $a = $this->ternary($n);
            $this->take(':');
            $b = $this->ternary($n);

            return $cond ? $a : $b;
        }

        return $cond;
    }

    protected const LEVELS = [['||'], ['&&'], ['==', '!='], ['<', '>', '<=', '>='], ['+', '-'], ['*', '/', '%']];

    protected function binary(int $n, int $level): int|bool
    {
        if ($level >= count(self::LEVELS)) {
            return $this->unary($n);
        }
        $left = $this->binary($n, $level + 1);
        while (in_array($this->peek(), self::LEVELS[$level], true)) {
            $op = $this->take();
            $right = $this->binary($n, $level + 1);
            $left = match ($op) {
                '||' => $left || $right,
                '&&' => $left && $right,
                '==' => (int) $left === (int) $right,
                '!=' => (int) $left !== (int) $right,
                '<' => $left < $right,
                '>' => $left > $right,
                '<=' => $left <= $right,
                '>=' => $left >= $right,
                '+' => (int) $left + (int) $right,
                '-' => (int) $left - (int) $right,
                '*' => (int) $left * (int) $right,
                '/' => (int) $right === 0 ? 0 : intdiv((int) $left, (int) $right),
                '%' => (int) $right === 0 ? 0 : (int) $left % (int) $right,
            };
        }

        return $left;
    }

    protected function unary(int $n): int|bool
    {
        $t = $this->take();
        if ($t === '!') {
            return ! $this->unary($n);
        }
        if ($t === '(') {
            $v = $this->ternary($n);
            $this->take(')');

            return $v;
        }
        if ($t === 'n') {
            return $n;
        }
        if (ctype_digit($t)) {
            return (int) $t;
        }
        throw new InvalidArgumentException("Unexpected “{$t}” in plural expression.");
    }
}
