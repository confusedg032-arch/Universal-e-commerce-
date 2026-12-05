<?php
declare(strict_types=1);

namespace App\Catalog;

use PDO;

/** Slugs: lower-case English letters, digits and hyphens only. */
final class Slug
{
    public const MAX = 160;

    /**
     * Latin letters that carry an accent, mapped to their plain form. Used only when the intl
     * extension is missing, so that a name typed with accents still gets a usable slug.
     */
    private const FOLD = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a',
        'À' => 'a', 'Á' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a', 'Å' => 'a', 'Ā' => 'a', 'Ă' => 'a', 'Ą' => 'a',
        'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'Ç' => 'c', 'Ć' => 'c', 'Č' => 'c',
        'ď' => 'd', 'đ' => 'd', 'Ď' => 'd', 'Đ' => 'd', 'ð' => 'd', 'Ð' => 'd',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e',
        'È' => 'e', 'É' => 'e', 'Ê' => 'e', 'Ë' => 'e', 'Ē' => 'e', 'Ė' => 'e', 'Ę' => 'e', 'Ě' => 'e',
        'ğ' => 'g', 'Ğ' => 'g',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'į' => 'i', 'Ì' => 'i', 'Í' => 'i', 'Î' => 'i', 'Ï' => 'i', 'Ī' => 'i', 'Į' => 'i',
        'ł' => 'l', 'Ł' => 'l',
        'ñ' => 'n', 'ń' => 'n', 'ň' => 'n', 'Ñ' => 'n', 'Ń' => 'n', 'Ň' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ō' => 'o', 'ő' => 'o',
        'Ò' => 'o', 'Ó' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o', 'Ø' => 'o', 'Ō' => 'o', 'Ő' => 'o',
        'ř' => 'r', 'Ř' => 'r',
        'ś' => 's', 'š' => 's', 'ş' => 's', 'Ś' => 's', 'Š' => 's', 'Ş' => 's',
        'ť' => 't', 'Ť' => 't', 'þ' => 'th', 'Þ' => 'th',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u',
        'Ù' => 'u', 'Ú' => 'u', 'Û' => 'u', 'Ü' => 'u', 'Ū' => 'u', 'Ů' => 'u', 'Ű' => 'u', 'Ų' => 'u',
        'ý' => 'y', 'ÿ' => 'y', 'Ý' => 'y', 'Ÿ' => 'y',
        'ž' => 'z', 'ź' => 'z', 'ż' => 'z', 'Ž' => 'z', 'Ź' => 'z', 'Ż' => 'z',
        'ß' => 'ss', 'æ' => 'ae', 'Æ' => 'ae', 'œ' => 'oe', 'Œ' => 'oe',
    ];

    /** Turns a name into a slug. Returns '' when the name has no usable English letters or digits (for example Bangla only). */
    public static function make(string $name): string
    {
        $s = $name;
        if (class_exists(\Normalizer::class)) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_KD);
            if (is_string($n)) {
                $s = preg_replace('/\p{Mn}+/u', '', $n) ?? $n; // strip accents (é -> e)
            }
        } else {
            $s = strtr($s, self::FOLD); // intl is optional: fold the common Latin accents by hand
        }
        $s = strtolower($s);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        $s = trim($s, '-');
        if (strlen($s) > self::MAX - 8) {
            $s = rtrim(substr($s, 0, self::MAX - 8), '-');
        }
        return $s;
    }

    public static function isValid(string $slug): bool
    {
        return strlen($slug) >= 1 && strlen($slug) <= self::MAX && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) === 1;
    }

    /**
     * Makes $base unique in $table.slug by adding -2, -3 ... ($exceptId is the row being edited).
     * Table name comes from code, never from a request.
     */
    public static function unique(PDO $pdo, string $table, string $base, ?int $exceptId = null): string
    {
        if (!in_array($table, ['products', 'categories'], true)) {
            throw new \InvalidArgumentException('Unknown table for slugs.');
        }
        $st = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE slug = ?" . ($exceptId !== null ? ' AND id <> ?' : ''));
        $candidate = $base;
        for ($i = 2; $i < 10000; $i++) {
            $st->execute($exceptId !== null ? [$candidate, $exceptId] : [$candidate]);
            if ((int) $st->fetchColumn() === 0) {
                return $candidate;
            }
            $candidate = $base . '-' . $i;
        }
        throw new \RuntimeException('Could not find a free slug.');
    }
}
