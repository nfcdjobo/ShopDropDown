<?php

namespace App\Services\VisitorTracking;

/**
 * Lecture simple de l'en-tête User-Agent (sans dépendance externe).
 *
 * Donne : type d'appareil, marque/modèle (Android et iOS), système, navigateur, robot.
 * Le navigateur complète ensuite ces infos (modèle exact via Client Hints quand il le permet).
 */
class UserAgentParser
{
    private const BOT_PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|facebot|embedly|quora link|whatsapp|telegrambot|'
        . 'preview|lighthouse|pagespeed|headless|phantomjs|curl|wget|python-requests|python-urllib|go-http|okhttp|java\/|'
        . 'axios|node-fetch|postman|insomnia|scrapy|httpclient|monitor|uptime|pingdom|semrush|ahrefs|mj12|dotbot|petalbot|bytespider|gptbot|claudebot/i';

    /**
     * @return array{device_type:string, device_brand:?string, device_model:?string, os_name:?string, os_version:?string,
     *               browser_name:?string, browser_version:?string, is_bot:bool}
     */
    public function parse(?string $ua): array
    {
        $ua = (string) $ua;

        $result = [
            'device_type'     => 'desktop',
            'device_brand'    => null,
            'device_model'    => null,
            'os_name'         => null,
            'os_version'      => null,
            'browser_name'    => null,
            'browser_version' => null,
            'is_bot'          => false,
        ];

        if ($ua === '' || preg_match(self::BOT_PATTERN, $ua)) {
            $result['device_type'] = 'bot';
            $result['is_bot'] = true;
            $result['browser_name'] = $this->botName($ua);

            return $result;
        }

        [$result['os_name'], $result['os_version']] = $this->os($ua);
        [$result['browser_name'], $result['browser_version']] = $this->browser($ua);
        [$result['device_brand'], $result['device_model']] = $this->device($ua, $result['os_name']);
        $result['device_type'] = $this->type($ua, $result['os_name']);

        return $result;
    }

    private function botName(string $ua): ?string
    {
        if ($ua === '') {
            return 'Inconnu (sans User-Agent)';
        }

        if (preg_match('/([A-Za-z\-]*(?:bot|crawler|spider)[A-Za-z\-]*)/i', $ua, $m)) {
            return substr($m[1], 0, 40);
        }

        return substr(strtok($ua, ' /'), 0, 40) ?: 'Robot';
    }

    /** @return array{0:?string,1:?string} */
    private function os(string $ua): array
    {
        if (preg_match('/Windows NT ([\d.]+)/', $ua, $m)) {
            $map = ['10.0' => '10/11', '6.3' => '8.1', '6.2' => '8', '6.1' => '7', '6.0' => 'Vista', '5.1' => 'XP'];

            return ['Windows', $map[$m[1]] ?? $m[1]];
        }
        if (preg_match('/Windows Phone(?: OS)? ([\d.]+)/', $ua, $m)) {
            return ['Windows Phone', $m[1]];
        }
        if (preg_match('/(?:iPhone|iPad|iPod).*? OS ([\d_]+)/', $ua, $m)) {
            return ['iOS', str_replace('_', '.', $m[1])];
        }
        if (preg_match('/Android(?: ([\d.]+))?/', $ua, $m)) {
            return ['Android', $m[1] ?? null];
        }
        if (preg_match('/HarmonyOS(?: ([\d.]+))?/', $ua, $m)) {
            return ['HarmonyOS', $m[1] ?? null];
        }
        if (preg_match('/KaiOS\/([\d.]+)/', $ua, $m)) {
            return ['KaiOS', $m[1]];
        }
        if (preg_match('/Mac OS X ([\d_.]+)/', $ua, $m)) {
            return ['macOS', str_replace('_', '.', $m[1])];
        }
        if (str_contains($ua, 'CrOS')) {
            return ['ChromeOS', null];
        }
        if (preg_match('/Tizen ?([\d.]+)?/', $ua, $m)) {
            return ['Tizen', $m[1] ?? null];
        }
        if (str_contains($ua, 'Linux')) {
            return ['Linux', null];
        }

        return [null, null];
    }

    /** @return array{0:?string,1:?string} */
    private function browser(string $ua): array
    {
        // L'ordre compte : beaucoup de navigateurs se déclarent aussi « Chrome » et « Safari ».
        $rules = [
            'Facebook'         => '/FBAV\/([\d.]+)/',
            'Instagram'        => '/Instagram ([\d.]+)/',
            'TikTok'           => '/(?:musical_ly|BytedanceWebview)[_\/]([\d.]+)/',
            'Snapchat'         => '/Snapchat\/([\d.]+)/',
            'Edge'             => '/Edg(?:e|A|iOS)?\/([\d.]+)/',
            'Opera Mini'       => '/Opera Mini\/([\d.]+)/',
            'Opera'            => '/(?:OPR|Opera|OPT)\/([\d.]+)/',
            'Samsung Internet' => '/SamsungBrowser\/([\d.]+)/',
            'UC Browser'       => '/UC ?Browser\/([\d.]+)/',
            'Huawei Browser'   => '/HuaweiBrowser\/([\d.]+)/',
            'Mi Browser'       => '/(?:MiuiBrowser|XiaoMi\/MiuiBrowser)\/([\d.]+)/',
            'Yandex'           => '/YaBrowser\/([\d.]+)/',
            'Brave'            => '/Brave\/([\d.]+)/',
            'Vivaldi'          => '/Vivaldi\/([\d.]+)/',
            'Firefox'          => '/(?:Firefox|FxiOS)\/([\d.]+)/',
            'Chrome'           => '/(?:Chrome|CriOS)\/([\d.]+)/',
            'Safari'           => '/Version\/([\d.]+).*Safari/',
            'Internet Explorer'=> '/(?:MSIE |Trident\/.*rv:)([\d.]+)/',
        ];

        foreach ($rules as $name => $pattern) {
            if (preg_match($pattern, $ua, $m)) {
                // WebView Android : « ; wv) » dans le User-Agent
                if ($name === 'Chrome' && str_contains($ua, '; wv)')) {
                    return ['Android WebView', $m[1]];
                }

                return [$name, $m[1]];
            }
        }

        if (preg_match('/(?:iPhone|iPad).*AppleWebKit(?!.*Safari)/', $ua)) {
            return ['iOS WebView', null];
        }

        return [null, null];
    }

    /** @return array{0:?string,1:?string} */
    private function device(string $ua, ?string $os): array
    {
        if (str_contains($ua, 'iPhone')) {
            return ['Apple', 'iPhone'];
        }
        if (str_contains($ua, 'iPad')) {
            return ['Apple', 'iPad'];
        }
        if (str_contains($ua, 'iPod')) {
            return ['Apple', 'iPod'];
        }
        if ($os === 'macOS') {
            return ['Apple', 'Mac'];
        }

        if ($os === 'Android' && preg_match('/Android[^;)]*;(?: [a-z]{2}[-_][a-z]{2};)? ?([^;)]+?)(?: Build\/[^;)]*)?(?:; wv)?\)/i', $ua, $m)) {
            $model = trim($m[1]);

            // Android 10+ masque souvent le modèle (« K ») : le navigateur l'enverra via Client Hints
            if ($model === '' || $model === 'K' || strcasecmp($model, 'wv') === 0) {
                return [null, null];
            }

            return [$this->brandFromModel($model), substr($model, 0, 120)];
        }

        return [null, null];
    }

    public function brandFromModel(?string $model): ?string
    {
        if (! $model) {
            return null;
        }

        $brands = [
            'Samsung'  => '/^(SM-|GT-|SCH-|SGH-|Galaxy|SAMSUNG)/i',
            'Tecno'    => '/^(TECNO|Tecno)/i',
            'Infinix'  => '/^(Infinix|X6\d{2}|X68\d)/i',
            'Itel'     => '/^(itel|W\d{4}|L\d{4}|A\d{3}W|P\d{3}L)/i',
            'Xiaomi'   => '/^(Redmi|Mi |MI |POCO|M\d{4}[A-Z]\d+[A-Z]|2\d{3}[A-Z0-9]{5,})/i',
            'Huawei'   => '/^(HUAWEI|[A-Z]{3}-(L|LX|AL|TL)\d)/i',
            'Honor'    => '/^(HONOR|HRY-|BMH-)/i',
            'Oppo'     => '/^(OPPO|CPH\d{4}|PB[A-Z]M\d)/i',
            'Realme'   => '/^(RMX\d{4}|realme)/i',
            'Vivo'     => '/^(vivo|V\d{4}[A-Z]?)/i',
            'OnePlus'  => '/^(ONEPLUS|[A-Z]{2}\d{4}$)/i',
            'Google'   => '/^(Pixel)/i',
            'Motorola' => '/^(moto|Motorola|XT\d{4})/i',
            'Nokia'    => '/^(Nokia|TA-\d{4})/i',
            'Sony'     => '/^(Sony|Xperia|[A-Z]\d{4}$)/i',
            'LG'       => '/^(LG|LM-)/i',
            'Lenovo'   => '/^(Lenovo|TB-)/i',
            'ZTE'      => '/^(ZTE)/i',
            'Alcatel'  => '/^(Alcatel|\d{4}[A-Z]$)/i',
        ];

        foreach ($brands as $brand => $pattern) {
            if (preg_match($pattern, $model)) {
                return $brand;
            }
        }

        return null;
    }

    private function type(string $ua, ?string $os): string
    {
        if (preg_match('/SmartTV|SMART-TV|HbbTV|NetCast|AppleTV|GoogleTV|Android TV|AFT[A-Z]|Roku|Web0S|BRAVIA/i', $ua)) {
            return 'tv';
        }
        if (preg_match('/iPad|Tablet|Tab(?!le)|Kindle|Silk|PlayBook|SM-T\d|SM-X\d|TB-\d|MediaPad/i', $ua)) {
            return 'tablet';
        }
        // Android sans « Mobile » = tablette
        if ($os === 'Android' && ! str_contains($ua, 'Mobile')) {
            return 'tablet';
        }
        if (preg_match('/Mobi|iPhone|iPod|Android|Windows Phone|KaiOS|Opera Mini|BlackBerry|BB10/i', $ua)) {
            return 'mobile';
        }

        return 'desktop';
    }
}
