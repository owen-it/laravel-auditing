<?php

namespace OwenIt\Auditing\Redactors;

class RightRedactor implements \OwenIt\Auditing\Contracts\AttributeRedactor
{
    /**
     * {@inheritdoc}
     */
    public static function redact($value): string
    {
        $total = mb_strlen($value);
        $tenth = (int) ceil($total / 10);

        // Make sure single character strings get redacted
        $length = ($total > $tenth) ? ($total - $tenth) : 1;

        $visible = mb_substr($value, 0, -$length);

        return $visible.str_repeat('#', $total - mb_strlen($visible));
    }
}
