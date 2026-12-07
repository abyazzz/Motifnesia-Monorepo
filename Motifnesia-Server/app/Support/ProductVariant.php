<?php

namespace App\Support;

class ProductVariant
{
    public const SIZES = ['S', 'M', 'L', 'XL'];

    public const SLEEVES = ['pendek' => 'Lengan Pendek', 'panjang' => 'Lengan Panjang'];

    public static function sleeve(?string $value): ?string
    {
        $value = preg_replace('/^lengan\s+/', '', strtolower(trim((string) $value)));

        return array_key_exists($value, self::SLEEVES) ? $value : null;
    }

    public static function sku(?string $productSku, string $sleeve, string $size): ?string
    {
        return $productSku ? $productSku.'-'.strtoupper($sleeve).'-'.$size : null;
    }
}
