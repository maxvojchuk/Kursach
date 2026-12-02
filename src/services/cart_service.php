<?php

function session_cart_items(): array
{
    $cart = $_SESSION['cart'] ?? [];
    if (!is_array($cart)) {
        $_SESSION['cart'] = [];
        return [];
    }

    $valid = [];
    foreach ($cart as $productId => $quantityMilli) {
        $id = filter_var((string) $productId, FILTER_VALIDATE_INT);
        if (
            $id !== false
            && $id > 0
            && is_int($quantityMilli)
            && $quantityMilli > 0
            && $quantityMilli <= 999999999999
        ) {
            $valid[(int) $id] = $quantityMilli;
        }
    }

    $_SESSION['cart'] = $valid;
    return $valid;
}
