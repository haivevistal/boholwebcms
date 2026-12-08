<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Support;

use App\Models\Option;
use App\Sdk\Hook;
use Throwable;

/**
 * Key/value site settings (the Setting class). Values are JSON encoded so
 * arrays, booleans and numbers keep their type.
 *
 * Hooks:  setting.preload:{name}, setting.default:{name}, setting.value:{name},
 *         setting.before_save(:{name}), setting.saving, setting.saved(:{name}),
 *         setting.added(:{name}), setting.deleting, setting.deleted(:{name})
 */
class Options
{
    /** @var array<string, mixed>|null */
    protected ?array $cache = null;

    /** @var array<string, true> */
    protected array $missing = [];

    public function get(string $name, mixed $default = null): mixed
    {
        $pre = Hook::process("setting:preload:{$name}", false, $name, $default);
        if ($pre !== false) {
            return $pre;
        }

        $this->load();

        if (array_key_exists($name, $this->cache)) {
            $value = $this->cache[$name];
        } elseif (isset($this->missing[$name])) {
            return Hook::process("setting:default:{$name}", $default, $name);
        } else {
            // Not autoloaded — fetch on demand.
            $row = $this->query(fn () => Option::where('name', $name)->first());
            if (! $row) {
                $this->missing[$name] = true;

                return Hook::process("setting:default:{$name}", $default, $name);
            }
            $value = $this->decode($row->value);
            $this->cache[$name] = $value;
        }

        return Hook::process("setting:value:{$name}", $value, $name);
    }

    public function update(string $name, mixed $value, ?bool $autoload = null): bool
    {
        $this->load();
        $old = $this->get($name);

        $value = Hook::process("setting:before_save:{$name}", $value, $old, $name);
        $value = Hook::process('setting:before_save', $value, $name, $old);

        if ($value === $old && array_key_exists($name, $this->cache)) {
            return false;
        }

        $exists = array_key_exists($name, $this->cache) || Option::where('name', $name)->exists();

        Hook::trigger('setting:saving', $name, $old, $value);

        $attrs = ['value' => $this->encode($value)];
        if ($autoload !== null || ! $exists) {
            $attrs['autoload'] = $autoload ?? true;
        }

        Option::updateOrCreate(['name' => $name], $attrs);

        $this->cache[$name] = $value;
        unset($this->missing[$name]);

        if ($exists) {
            Hook::trigger("setting:saved:{$name}", $old, $value, $name);
            Hook::trigger('setting:saved', $name, $old, $value);
        } else {
            Hook::trigger("setting:added:{$name}", $name, $value);
            Hook::trigger('setting:added', $name, $value);
        }

        return true;
    }

    public function add(string $name, mixed $value, bool $autoload = true): bool
    {
        $this->load();
        if (array_key_exists($name, $this->cache) || Option::where('name', $name)->exists()) {
            return false;
        }

        return $this->update($name, $value, $autoload);
    }

    public function delete(string $name): bool
    {
        Hook::trigger('setting:deleting', $name);
        $deleted = Option::where('name', $name)->delete() > 0;
        unset($this->cache[$name]);
        $this->missing[$name] = true;

        if ($deleted) {
            Hook::trigger("setting:deleted:{$name}", $name);
            Hook::trigger('setting:deleted', $name);
        }

        return $deleted;
    }

    public function flush(): void
    {
        $this->cache = null;
        $this->missing = [];
    }

    protected function load(): void
    {
        if ($this->cache !== null) {
            return;
        }

        $this->cache = [];
        $rows = $this->query(fn () => Option::where('autoload', true)->get(['name', 'value'])) ?? [];
        foreach ($rows as $row) {
            $this->cache[$row->name] = $this->decode($row->value);
        }
    }

    protected function query(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable) {
            return null; // not installed yet
        }
    }

    protected function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function decode(?string $value): mixed
    {
        if ($value === null) {
            return null;
        }
        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
