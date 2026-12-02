<?php

function quantity_to_milli(string $quantity): int
{
    if (preg_match('/\A(\d{1,9})(?:\.(\d{1,3}))?\z/', $quantity, $matches) !== 1) {
        throw new DomainException('Кількість має бути невід’ємною та містити не більше трьох знаків після крапки.');
    }

    $fraction = str_pad($matches[2] ?? '', 3, '0');
    return ((int) $matches[1] * 1000) + (int) $fraction;
}

function quantity_from_milli(int $quantity): string
{
    if ($quantity < 0 || $quantity > 999999999999) {
        throw new InvalidArgumentException('Кількість виходить за межі підтримуваного значення.');
    }

    return intdiv($quantity, 1000) . '.' . str_pad((string) ($quantity % 1000), 3, '0', STR_PAD_LEFT);
}
