<?php

/*
 * Test doubles for the two YOOtheme Pro services the core talks to: the configuration and the translator. Unit tests run
 * without YOOtheme; these keep only the behaviour the core relies on. Here and not in a test file, because a mutation run
 * loads each test file alone.
 */

declare(strict_types=1);

namespace YOOtheme {
    if (!interface_exists(Config::class)) {
        interface Config
        {
            public function get(string $key, mixed $default = null): mixed;

            public function set(string $key, mixed $value): static;
        }

        interface Translator
        {
            public function getLocale(): ?string;

            public function addResource(string $resource, ?string $locale = null): static;

            /** @param array<string, string> $parameters */
            public function trans(string $id, array $parameters = [], ?string $locale = null): string;
        }
    }
}

namespace DisplayConditions\Tests\Support {
    use YOOtheme\Config;
    use YOOtheme\Translator;

    /** Values under the full key, in $values. */
    final class FakeConfig implements Config
    {
        /** @param array<string, mixed> $values */
        public function __construct(public array $values = []) {}

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->values[$key] ?? $default;
        }

        public function set(string $key, mixed $value): static
        {
            $this->values[$key] = $value;

            return $this;
        }
    }

    /** Knows the texts of the files it was given, like YOOtheme's; $texts is what YOOtheme itself translates. */
    final class FakeTranslator implements Translator
    {
        /** @var list<string> */
        public array $files = [];

        /** @param array<string, string> $texts */
        public function __construct(private readonly ?string $locale, private array $texts = []) {}

        public function getLocale(): ?string
        {
            return $this->locale;
        }

        public function addResource(string $resource, ?string $locale = null): static
        {
            $this->files[] = $resource;
            $this->texts = (array) json_decode((string) file_get_contents($resource), true) + $this->texts;

            return $this;
        }

        public function trans(string $id, array $parameters = [], ?string $locale = null): string
        {
            return $this->texts[$id] ?? $id;
        }
    }

    /** Sends PHP's error log to a file while a test runs. */
    final class LogFile
    {
        private readonly string $file;

        private readonly string $before;

        public function __construct()
        {
            $this->file = (string) tempnam(sys_get_temp_dir(), 'displayconditions-log');
            $this->before = (string) ini_set('error_log', $this->file);
        }

        /** @return list<string> without PHP's timestamp */
        public function lines(): array
        {
            $lines = file($this->file, FILE_IGNORE_NEW_LINES) ?: [];

            return array_map(static fn(string $line): string => (string) preg_replace('/^\[[^\]]*\] /', '', $line), $lines);
        }

        public function close(): void
        {
            ini_set('error_log', $this->before);
            unlink($this->file);
        }
    }
}
