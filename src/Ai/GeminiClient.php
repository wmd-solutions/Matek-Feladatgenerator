<?php

declare(strict_types=1);

/**
 * Fájl: src/Ai/GeminiClient.php
 * Funkció: Google Gemini és Gemma REST API kliens szigorú rövid időtúllépéssel (max 16 mp / hívás),
 *          cURL + PHP stream tartalékkal, SSL-fallback kezeléssel, automatikus elérhető modell
 *          felderítéssel (`models` végpont) és Zrínyi A–E válasz-normalizálással.
 */

namespace App\Ai;

use App\Logging\DebugLogger;

final class GeminiClient
{
    public const array GRADE_LEVELS = [
        '1-2' => '1–2. osztály (Kezdő logika)',
        '3-4' => '3–4. osztály (Zrínyi jellegű)',
        '5-6' => '5–6. osztály (Haladó fejtörők)',
        '7-8' => '7–8. osztály (Verseny kihívás)',
    ];

    public const array STORY_THEMES = [
        'vegyes'      => 'Sokszínű vegyes (minden feladat más világ)',
        'kaland'      => 'Űrutazás, kalózok és kincsvadászat',
        'allatvilag'  => 'Állatkert, erdei lakók és természet',
        'mese'        => 'Sárkányok, lovagok és varázslók',
        'mindennapok' => 'Sport, utazás, vásárlás és játékok',
        'detektiv'    => 'Nyomozás, titkosírás és logikai rejtélyek',
    ];

    public function __construct(
        private readonly DebugLogger $logger,
    ) {
    }

    /**
     * Egyetlen AI modell meghívásával kísérli meg legenerálni 1 oldalnyi Zrínyi-feladatot.
     * Sosem lép túl a megadott rövid időtúllépésen (pl. 15 mp), így Cloudflare 524/500 kizárt!
     *
     * @param array<string, mixed> $params
     * @return array{
     *   ok: bool,
     *   retryable?: bool,
     *   tasks?: list<array<string, mixed>>,
     *   model?: string,
     *   error?: string,
     *   http_code?: int
     * }
     */
    public function generateSingleModelAttempt(
        string $apiKey,
        string $model,
        int $timeoutSec,
        array $params
    ): array {
        $hasCurl = function_exists('curl_init');
        $hasUrlFopen = (bool) ini_get('allow_url_fopen');

        if (!$hasCurl && !$hasUrlFopen) {
            return [
                'ok'        => false,
                'retryable' => false,
                'error'     => 'Sem a PHP cURL, sem az allow_url_fopen nincs engedélyezve a szerveren.',
            ];
        }

        $safeTimeout = max(6, min(16, $timeoutSec));
        $count = max(1, min(15, (int) ($params['ai_db'] ?? 6)));
        $szamkor = max(10, min(100_000, (int) ($params['szamkor'] ?? 100)));
        $evfolyamKey = (string) ($params['ai_evfolyam'] ?? '3-4');
        $evfolyamLabel = self::GRADE_LEVELS[$evfolyamKey] ?? self::GRADE_LEVELS['3-4'];
        $temaKey = (string) ($params['ai_temavilag'] ?? 'vegyes');
        $temaLabel = self::STORY_THEMES[$temaKey] ?? self::STORY_THEMES['vegyes'];
        $egyediTema = mb_substr(trim((string) ($params['ai_egyedi_tema'] ?? '')), 0, 220);
        $nehezebb = !empty($params['nehezebb']);
        $szuperKonnyu = !empty($params['szuper_konnyu']);

        $payloadJson = $this->buildRequestPayload(
            model: $model,
            count: $count,
            szamkor: $szamkor,
            evfolyamLabel: $evfolyamLabel,
            temavilagLabel: $temaLabel,
            egyediTema: $egyediTema,
            nehezebb: $nehezebb,
            szuperKonnyu: $szuperKonnyu,
        );

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($model)
            . ':generateContent?key='
            . rawurlencode($apiKey);

        $sslVerify = true;
        $t0 = microtime(true);
        $res = $this->httpRequest($url, 'POST', $payloadJson, $hasCurl, $sslVerify, $safeTimeout);

        if ($res['net_errno'] === 60 && $sslVerify) {
            $sslVerify = false;
            $this->logger->warning('Helyi CA tanúsítvány hiba, újrapróbálás SSL ellenőrzés nélkül.', ['model' => $model]);
            $res = $this->httpRequest($url, 'POST', $payloadJson, $hasCurl, $sslVerify, $safeTimeout);
        }

        $elapsedMs = (int) round((microtime(true) - $t0) * 1000);
        $httpCode = $res['http_code'];

        $this->logger->info('Gemini API hívás befejeződött.', [
            'model'      => $model,
            'http_code'  => $httpCode,
            'net_errno'  => $res['net_errno'],
            'elapsed_ms' => $elapsedMs,
        ]);

        // Időtúllépés (cURL 28) esetén azonnal jelezzük, hogy váltson a következő modellre!
        if ($res['net_errno'] === 28) {
            return [
                'ok'        => false,
                'retryable' => true,
                'http_code' => 408,
                'error'     => "A(z) {$model} modell nem válaszolt {$safeTimeout} mp alatt, váltás tartalék modellre.",
            ];
        }

        if ($res['net_error'] !== '') {
            return [
                'ok'        => false,
                'retryable' => false,
                'http_code' => 0,
                'error'     => 'Hálózati kapcsolódási hiba: ' . $res['net_error'],
            ];
        }

        $decoded = json_decode($res['body'], true);

        if ($httpCode !== 200) {
            $apiMsg = (string) ($decoded['error']['message'] ?? "HTTP {$httpCode} válasz");
            $retryable = in_array($httpCode, [400, 404, 408, 429, 500, 502, 503, 504], true);
            // Érvénytelen API kulcs esetén ne próbálja végig a többi modellt
            if ($httpCode === 400 && stripos($apiMsg, 'API key not valid') !== false) {
                $retryable = false;
            }
            if ($httpCode === 403) {
                $retryable = false;
            }

            return [
                'ok'        => false,
                'retryable' => $retryable,
                'http_code' => $httpCode,
                'error'     => "Gemini API ({$model}, HTTP {$httpCode}): {$apiMsg}",
            ];
        }

        $rawText = trim((string) ($decoded['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $rawText) ?? $rawText;
        $parsedTasks = json_decode($cleanJson, true);

        if (!is_array($parsedTasks) || $parsedTasks === []) {
            $this->logger->warning('Az AI modell válasza nem volt érvényes JSON tömb.', [
                'model'   => $model,
                'snippet' => mb_substr($rawText, 0, 300),
            ]);
            return [
                'ok'        => false,
                'retryable' => true,
                'http_code' => 200,
                'error'     => "A(z) {$model} válasza nem volt feldolgozható JSON tömb.",
            ];
        }

        $normalized = $this->normalizeTasks($parsedTasks);
        if ($normalized === []) {
            return [
                'ok'        => false,
                'retryable' => true,
                'http_code' => 200,
                'error'     => "A(z) {$model} válaszából nem sikerült érvényes feladatokat kinyerni.",
            ];
        }

        return [
            'ok'    => true,
            'model' => $model,
            'tasks' => $normalized,
        ];
    }

    /**
     * Lekérdezi az API kulcshoz ténylegesen elérhető szöveggeneráló modelleket tartalékként.
     *
     * @return list<string>
     */
    public function discoverAvailableModels(string $apiKey): array
    {
        $hasCurl = function_exists('curl_init');
        if (!$hasCurl && !(bool) ini_get('allow_url_fopen')) {
            return [];
        }

        $sslVerify = true;
        $url = 'https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode($apiKey);
        $res = $this->httpRequest($url, 'GET', null, $hasCurl, $sslVerify, 10);

        if ($res['net_errno'] === 60 && $sslVerify) {
            $sslVerify = false;
            $res = $this->httpRequest($url, 'GET', null, $hasCurl, $sslVerify, 10);
        }

        if ($res['net_error'] !== '' || $res['http_code'] !== 200) {
            return [];
        }

        $data = json_decode($res['body'], true);
        if (!isset($data['models']) || !is_array($data['models'])) {
            return [];
        }

        $gemini = [];
        $gemma = [];
        foreach ($data['models'] as $item) {
            $methods = $item['supportedGenerationMethods'] ?? [];
            if (!is_array($methods) || !in_array('generateContent', $methods, true)) {
                continue;
            }
            $name = (string) preg_replace('#^models/#', '', (string) ($item['name'] ?? ''));
            if ($name === '' || preg_match('/(embedding|imagen|veo|tts|audio|robotics|computer-use|image)/i', $name) === 1) {
                continue;
            }
            if (stripos($name, 'gemini') !== false) {
                $gemini[] = $name;
            } elseif (stripos($name, 'gemma') !== false) {
                $gemma[] = $name;
            }
        }

        return array_values(array_unique(array_merge($gemini, $gemma)));
    }

    private function buildRequestPayload(
        string $model,
        int $count,
        int $szamkor,
        string $evfolyamLabel,
        string $temavilagLabel,
        string $egyediTema,
        bool $nehezebb,
        bool $szuperKonnyu,
    ): string {
        $mathDomains = [
            'kombinatorika és leszámlálás (hányféleképpen állítható össze, számjegyek variációi)',
            'időszámítás és naptár (órák, percek, napok, hetek közötti összefüggések)',
            'életkorok és korkülönbségek (többszörösök, múltbeli és jövőbeli életkorok)',
            'logikai következtetés és kizárásos párosítás (ki mit visel, ki hol lakik, ki mit hozott)',
            'számelméleti fejtörő (számjegyek összege, szorzata, páros-páratlan, maradékos osztás)',
            'mértékegységek és mennyiségek (hosszúság, űrtartalom, tömeg, pénzváltás)',
            'törtrészek szemléletes használata (fele, harmada, negyede, ötöde történetben)',
            'skatulya-elv és legrosszabb eset vizsgálata (legkevesebb hányat kell húzni)',
            'sorozatok, szabályfelismerés és duplázódás/feleződés',
            'geometriai gondolkodás szövegesen (kocka lapjai-élei-csúcsai, négyzetrács, kerület)',
            'visszafelé gondolkodás (gondoltam egy számra, fordított műveletsorok)',
            'kakukktojás és igaz/hamis állítások összehasonlítása',
        ];
        shuffle($mathDomains);
        $selectedDomains = array_slice($mathDomains, 0, min($count, count($mathDomains)));

        $difficultyInstruction = match (true) {
            $szuperKonnyu => 'Szuper könnyű, bátorító szint: rövid, világos szöveg, 1–2 egyszerű lépés kis számokkal.',
            $nehezebb     => 'Nehezített döntős szint: több lépéses logikai láncolat, rejtett feltétel, trükkös zavaró válaszokkal.',
            default       => 'Normál versenyfeladat-szint: igényeljen 2–3 logikai lépést, csavaros, de egyértelmű megfogalmazással.',
        };

        $customNote = $egyediTema !== ''
            ? "Külön tanári/szülői kérés, amit építs be a feladatokba: \"{$egyediTema}\"."
            : 'Használj változatos, élvezetes, gyerekbarát szereplőket és helyszíneket.';

        $entropySeed = bin2hex(random_bytes(4));

        $systemPrompt = <<<SYS
Te egy kiváló magyar általános iskolai matematikaverseny-feladatíró (Zrínyi Ilona Matematikaverseny és Kenguru stílusban) vagy.
Feladatod egyedi, kreatív, sokszínű és matematikailag 100%-ig pontos feleletválasztós (5 opciós) feladatok készítése magyar nyelven.

SZIGORÚ SZABÁLYOK:
1. Minden feladat legyen teljesen önállóan, külső kép vagy ábra nélkül is egyértelműen értelmezhető és megoldható!
2. A feladatsoron belül MINDEN EGYES feladat más matematikai ötlettel és más kerettörténettel készüljön!
3. Minden feladathoz pontosan 5 különböző válaszlehetőséget adj meg az `options` tömbben.
4. A `correct_answer` mező karakterre pontosan egyezzen meg az `options` tömb egyik elemével!
5. A 4 hibás válasz tipikus tanulói tévesztések eredménye legyen (pl. részeredmény, ±1 eltérés, fordított művelet).
6. Ellenőrizd a számítást, hogy az `explanation` levezetése és a `correct_answer` tökéletesen megegyezzen!
SYS;

        $userPrompt = "Generálj pontosan {$count} darab változatos, Zrínyi-típusú matematikai feladatot!\n"
            . "- Célcsoport: {$evfolyamLabel}\n"
            . "- Ajánlott számkör: legfeljebb {$szamkor} körüli számok\n"
            . "- Nehézség: {$difficultyInstruction}\n"
            . "- Témavilág: {$temavilagLabel}\n"
            . "- {$customNote}\n"
            . "- Egyediség azonosító: {$entropySeed}\n"
            . "- Matematikai területek:\n  * " . implode("\n  * ", $selectedDomains);

        if (stripos($model, 'gemma') !== false) {
            $compatText = $systemPrompt . "\n\n" . $userPrompt
                . "\n\nFONTOS: Kizárólag érvényes JSON tömböt adj vissza, markdown kódblokk nélkül! "
                . 'Minden elem kulcsai: category, story_theme, question, options (5 elemű tömb), correct_answer, explanation.';

            return (string) json_encode([
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $compatText]]],
                ],
                'generationConfig' => ['temperature' => 0.85],
            ], JSON_UNESCAPED_UNICODE);
        }

        return (string) json_encode([
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'generationConfig' => [
                'temperature'      => 0.9,
                'responseMimeType' => 'application/json',
                'responseSchema'   => [
                    'type'  => 'ARRAY',
                    'items' => [
                        'type'       => 'OBJECT',
                        'properties' => [
                            'category'       => ['type' => 'STRING'],
                            'story_theme'    => ['type' => 'STRING'],
                            'question'       => ['type' => 'STRING'],
                            'options'        => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            'correct_answer' => ['type' => 'STRING'],
                            'explanation'    => ['type' => 'STRING'],
                        ],
                        'required' => ['category', 'story_theme', 'question', 'options', 'correct_answer', 'explanation'],
                    ],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<mixed> $rawTasks
     * @return list<array{category: string, story_theme: string, question: string, options: array<string, string>, correct_letter: string, explanation: string}>
     */
    private function normalizeTasks(array $rawTasks): array
    {
        $letters = ['A', 'B', 'C', 'D', 'E'];
        $normalized = [];

        foreach ($rawTasks as $item) {
            if (!is_array($item)) {
                continue;
            }
            $question = trim((string) ($item['question'] ?? ''));
            $correct = trim((string) ($item['correct_answer'] ?? ''));
            $explanation = trim((string) ($item['explanation'] ?? ''));
            $category = trim((string) ($item['category'] ?? 'AI Matek')) ?: 'AI Matek';
            $theme = trim((string) ($item['story_theme'] ?? 'Küldetés')) ?: 'Küldetés';
            $optsRaw = is_array($item['options'] ?? null) ? $item['options'] : [];

            if ($question === '' || $correct === '') {
                continue;
            }

            $opts = [];
            foreach ($optsRaw as $opt) {
                $str = trim((string) $opt);
                if ($str !== '' && !in_array($str, $opts, true)) {
                    $opts[] = $str;
                }
            }

            if (!in_array($correct, $opts, true)) {
                if (count($opts) >= 5) {
                    $opts[array_rand($opts)] = $correct;
                } else {
                    $opts[] = $correct;
                }
            }

            $filler = 1;
            while (count($opts) < 5) {
                $cand = is_numeric($correct) ? (string) ((int) $correct + $filler) : ($correct . ' (' . $filler . ')');
                if (!in_array($cand, $opts, true)) {
                    $opts[] = $cand;
                }
                $filler++;
            }
            $opts = array_slice($opts, 0, 5);

            if (count(array_filter($opts, 'is_numeric')) === 5) {
                usort($opts, static fn(string $a, string $b): int => (int) $a <=> (int) $b);
            } else {
                shuffle($opts);
            }

            $mappedOptions = [];
            $correctLetter = 'A';
            foreach ($letters as $idx => $letter) {
                $mappedOptions[$letter] = $opts[$idx];
                if ($opts[$idx] === $correct) {
                    $correctLetter = $letter;
                }
            }

            $normalized[] = [
                'category'       => $category,
                'story_theme'    => $theme,
                'question'       => $question,
                'options'        => $mappedOptions,
                'correct_letter' => $correctLetter,
                'explanation'    => $explanation !== '' ? $explanation : ('A helyes válasz: ' . $correct . '.'),
            ];
        }

        return $normalized;
    }

    /**
     * @return array{body: string, http_code: int, net_errno: int, net_error: string}
     */
    private function httpRequest(
        string $url,
        string $method,
        ?string $body,
        bool $hasCurl,
        bool $sslVerify,
        int $timeoutSec
    ): array {
        if ($hasCurl) {
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeoutSec,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => $sslVerify,
                CURLOPT_SSL_VERIFYHOST => $sslVerify ? 2 : 0,
            ];
            if ($method === 'POST') {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
                $opts[CURLOPT_POSTFIELDS] = (string) $body;
            }
            curl_setopt_array($ch, $opts);

            $respBody = (string) curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errno = curl_errno($ch);
            $err = curl_error($ch);
            curl_close($ch);

            return [
                'body'      => $respBody,
                'http_code' => $httpCode,
                'net_errno' => $errno,
                'net_error' => $err,
            ];
        }

        $httpOpts = [
            'method'        => $method,
            'timeout'       => $timeoutSec,
            'ignore_errors' => true,
        ];
        if ($method === 'POST') {
            $httpOpts['header'] = "Content-Type: application/json\r\n";
            $httpOpts['content'] = (string) $body;
        }
        $ctx = stream_context_create([
            'http' => $httpOpts,
            'ssl'  => [
                'verify_peer'      => $sslVerify,
                'verify_peer_name' => $sslVerify,
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        $httpCode = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $hdr) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $hdr, $m) === 1) {
                    $httpCode = (int) $m[1];
                }
            }
        }

        if ($raw === false) {
            $last = error_get_last();
            $msg = $last['message'] ?? 'Stream HTTP hívás sikertelen.';
            $isTimeout = stripos($msg, 'timed out') !== false;
            return [
                'body'      => '',
                'http_code' => $httpCode,
                'net_errno' => $isTimeout ? 28 : 60,
                'net_error' => $msg,
            ];
        }

        return [
            'body'      => (string) $raw,
            'http_code' => $httpCode,
            'net_errno' => 0,
            'net_error' => '',
        ];
    }
}