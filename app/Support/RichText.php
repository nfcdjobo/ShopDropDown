<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Texte riche saisi avec Summernote (description complète des produits).
 *
 * Le HTML est filtré par liste blanche à l'enregistrement ET à l'affichage : seules les balises
 * de mise en forme passent (paragraphes, titres, gras, listes, liens…). Scripts, styles,
 * attributs on*, iframes et images sont supprimés.
 */
class RichText
{
    /** Balises autorisées => attributs autorisés */
    private const ALLOWED = [
        'p' => [], 'br' => [], 'hr' => [],
        'h2' => [], 'h3' => [], 'h4' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'strike' => [],
        'ul' => [], 'ol' => [], 'li' => [],
        'blockquote' => [], 'span' => [], 'div' => [],
        'a' => ['href', 'title'],
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer) {
            return self::$sanitizer;
        }

        $config = (new HtmlSanitizerConfig())
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank')
            ->withMaxInputLength(200_000);

        foreach (self::ALLOWED as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        return self::$sanitizer = new HtmlSanitizer($config);
    }

    /** Contient des balises HTML (sinon : ancien texte brut saisi avant l'éditeur). */
    public static function isHtml(?string $value): bool
    {
        return $value !== null && preg_match('/<\/?[a-z][\s\S]*>/i', $value) === 1;
    }

    /**
     * À l'enregistrement : HTML nettoyé, ou null si rien de lisible (ex. « <p><br></p> » d'un éditeur vide).
     * Un texte brut est gardé tel quel (il sera mis en forme à l'affichage).
     */
    public static function clean(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        if (!self::isHtml($value)) {
            return trim($value);
        }

        $html = trim(self::sanitizer()->sanitize($value));

        return self::toPlainText($html) === '' ? null : $html;
    }

    /** À l'affichage : HTML sûr ; un ancien texte brut garde ses retours à la ligne. */
    public static function render(?string $value): HtmlString
    {
        if ($value === null || trim($value) === '') {
            return new HtmlString('');
        }

        if (!self::isHtml($value)) {
            $paragraphs = preg_split('/\R{2,}/', trim($value));

            return new HtmlString(collect($paragraphs)
                ->map(fn ($p) => '<p>' . nl2br(e($p), false) . '</p>')
                ->implode(''));
        }

        return new HtmlString(self::sanitizer()->sanitize($value));
    }

    /** Version texte (balises retirées), pour un résumé, une meta description ou une recherche. */
    public static function toPlainText(?string $value, ?int $limit = null): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>', '</h2>', '</h3>', '</h4>'], ' ', (string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)));

        return $limit ? Str::limit($text, $limit) : $text;
    }
}
