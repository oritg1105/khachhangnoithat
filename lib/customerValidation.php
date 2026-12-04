<?php

function normalizeCustomerName($value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $name = trim(preg_replace('/\s+/u', ' ', $value));
    if (class_exists('Normalizer')) {
        $normalized = Normalizer::normalize($name, Normalizer::FORM_C);
        if (is_string($normalized)) {
            $name = $normalized;
        }
    }
    if (preg_match_all('/./us', $name, $characters) === false) {
        return null;
    }
    $length = count($characters[0]);
    if ($length < 2 || $length > 120 ||
        !preg_match("/^\\p{L}[\\p{L}\\p{M}]*(?:[ '’-]\\p{L}[\\p{L}\\p{M}]*)*$/u", $name)) {
        return null;
    }

    return $name;
}

function customerTextLength(string $value): ?int
{
    if (preg_match_all('/./us', $value, $characters) === false) {
        return null;
    }

    return count($characters[0]);
}

function normalizeVietnamesePhone($value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $phone = preg_replace('/[\s().-]/u', '', trim($value));
    if (str_starts_with($phone, '+84')) {
        $phone = '0' . substr($phone, 3);
    } elseif (str_starts_with($phone, '84')) {
        $phone = '0' . substr($phone, 2);
    }

    return preg_match('/^0(?:(?:3|5|7|8|9)\d{8}|2\d{8,9})$/', $phone) ? $phone : null;
}
