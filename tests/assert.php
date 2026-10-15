<?php
declare(strict_types=1);

function assert_same($expected, $actual, string $label = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            '%sexpected %s, got %s',
            $label !== '' ? "$label: " : '',
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

function assert_true(bool $condition, string $label = 'condition'): void
{
    if (!$condition) {
        throw new RuntimeException("$label is false");
    }
}

function assert_false(bool $condition, string $label = 'condition'): void
{
    if ($condition) {
        throw new RuntimeException("$label is true");
    }
}
