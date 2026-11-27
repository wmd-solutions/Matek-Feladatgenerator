<?php

declare(strict_types=1);

/**
 * =============================================================================
 * Mentési útvonal: worksheets/ai_asszisztens.php
 * Funkció: Drop-in AI feladatlap modul — Google Gemini / Gemma alapú, változatos
 *          kerettörténetű Zrínyi-típusú (A–E) feladatgenerátor.
 *          A tényleges generálást az `AiJobManager` + `ai-worker-client.js`
 *          aszinkron háttérmunkás végzi rövid (< 16 mp) mikro-lépésekben,
 *          így a Cloudflare 500 / 524 időtúllépés fizikailag kizárt!
 * =============================================================================
 */

use App\Ai\GeminiClient;
use App\Config\AppConfig;
use App\Worksheet\AbstractWorksheet;
use App\Worksheet\WorksheetContext;

return new class extends AbstractWorksheet {
    public function id(): string
    {
        return 'ai_asszisztens';
    }

    public function title(): string
    {
        return 'AI Asszisztens (Zrínyi)';
    }

    public function category(): string
    {
        return 'Matek Gyakorlás';
    }

    public function order(): int
    {
        return 20;
    }

    public function badge(): string
    {
        return 'AI';
    }

    public function icon(): string
    {
        return 'fa-solid fa-wand-magic-sparkles';
    }

    public function description(): string
    {
        return 'Mesterséges intelligencia által írt egyedi Zrínyi-versenyfeladatok aszinkron háttérmunkással';
    }

    public function supportsHard(): bool
    {
        return true;
    }

    public function supportsSuperEasy(): bool
    {
        return true;
    }

    public function isAsyncAi(): bool
    {
        return true;
    }

    public function miniPreviewHtml(): string
    {
        return <<<HTML
<div class="mini-preview flex flex-col items-center justify-center gap-2 text-sm">
    <div class="text-cyan-400 font-extrabold flex items-center gap-1.5">
        <i class="fa-solid fa-wand-magic-sparkles"></i> AI Feladatíró
    </div>
    <div class="flex items-center gap-1 text-xs">
        <span class="px-2 py-0.5 rounded-full bg-slate-700 text-slate-300">A</span>
        <span class="px-2 py-0.5 rounded-full bg-slate-700 text-slate-300">B</span>
        <span class="px-2 py-0.5 rounded-full bg-emerald-500 text-slate-950 font-black">C ✓</span>
        <span class="px-2 py-0.5 rounded-full bg-slate-700 text-slate-300">D</span>
        <span class="px-2 py-0.5 rounded-full bg-slate-700 text-slate-300">E</span>
    </div>
</div>
HTML;
    }

    public function renderFiltersHtml(WorksheetContext $ctx): string
    {
        $aiDb = $ctx->intParam('ai_db', 6, 1, 15);
        $evfolyam = $ctx->stringParam('ai_evfolyam', '3-4', array_keys(GeminiClient::GRADE_LEVELS));
        $temavilag = $ctx->stringParam('ai_temavilag', 'vegyes', array_keys(GeminiClient::STORY_THEMES));
        $egyediTema = $ctx->stringParam('ai_egyedi_tema', '', null, 220);

        $serializable = $ctx->toSerializableParams();
        /** @var list<string> $configuredModels */
        $configuredModels = is_array($serializable['_ai_models'] ?? null) && $serializable['_ai_models'] !== []
            ? array_values(array_map('strval', $serializable['_ai_models']))
            : AppConfig::DEFAULT_GEMINI_MODELS;

        $allowedModelChoices = array_merge(['auto'], $configuredModels);
        $valasztottModell = $ctx->stringParam('ai_modell', 'auto', $allowedModelChoices);

        $modelOptions = ['auto' => 'Automatikus (fallback sorrend)'];
        foreach ($configuredModels as $modelName) {
            $modelOptions[$modelName] = $modelName;
        }

        $eEgyedi = $this->esc($egyediTema);

        $html = $this->renderNumberField('ai_db', 'Feladat / oldal', $aiDb, 1, 15)
            . $this->renderSelectField('ai_evfolyam', 'Évfolyam / szint', $evfolyam, GeminiClient::GRADE_LEVELS, 'col-span-6 sm:col-span-4 lg:col-span-2')
            . $this->renderSelectField('ai_temavilag', 'Témavilág', $temavilag, GeminiClient::STORY_THEMES, 'col-span-6 sm:col-span-4 lg:col-span-2')
            . $this->renderSelectField('ai_modell', 'AI Modell', $valasztottModell, $modelOptions, 'col-span-12 sm:col-span-4 lg:col-span-2');

        $html .= <<<HTML
<div class="col-span-12">
    <label for="f_ai_egyedi_tema" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5">
        <i class="fa-solid fa-wand-magic-sparkles text-cyan-400 mr-1"></i>Egyedi tanári / szülői kérés (opcionális)
    </label>
    <input type="text" id="f_ai_egyedi_tema" name="ai_egyedi_tema" value="{$eEgyedi}" maxlength="220"
           placeholder="Pl.: Legyen benne sok időszámítás, pénzes vásárlás, skatulya-elv vagy focis kerettörténet..."
           class="w-full rounded-xl bg-slate-900/70 border border-slate-700/80 px-3.5 py-2 text-sm text-white placeholder-slate-400 focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 outline-none transition">
</div>
HTML;

        return $html;
    }

    public function generate(WorksheetContext $ctx): array
    {
        $hasValidKey = $ctx->boolParam('_ai_has_key', false);

        if (!$hasValidKey) {
            $missingKeyHtml = <<<HTML
<div class="no-print max-w-2xl mx-auto p-6 rounded-2xl bg-amber-500/10 border border-amber-500/40 text-center space-y-4">
    <div class="w-14 h-14 mx-auto rounded-2xl bg-amber-500/20 border border-amber-400/40 flex items-center justify-center text-amber-300 text-2xl">
        <i class="fa-solid fa-key"></i>
    </div>
    <h3 class="text-lg font-extrabold app-heading-text">Gemini API kulcs beállítása szükséges</h3>
    <p class="text-sm app-muted-text leading-relaxed">
        Az AI Feladatíró használatához kattints a jobb felső sarokban található
        <strong><i class="fa-solid fa-sliders text-cyan-400 mx-1"></i>Adminisztráció & AI Beállítások</strong> gombra,
        és add meg a Google AI Studio (Gemini) API kulcsodat — FTP feltöltés nélkül azonnal elmenthető!
    </p>
    <div>
        <button type="button" onclick="document.getElementById('btn-open-admin')?.click();"
                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-sm font-black shadow-lg transition">
            <i class="fa-solid fa-sliders"></i> AI Kulcs Megadása Most
        </button>
    </div>
</div>
HTML;
            return ['pages' => [$missingKeyHtml]];
        }

        $readyHtml = <<<HTML
<div class="no-print max-w-2xl mx-auto p-8 rounded-2xl bg-cyan-500/10 border border-cyan-500/30 text-center space-y-4">
    <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-br from-cyan-400 to-blue-600 flex items-center justify-center text-slate-950 text-2xl shadow-lg shadow-cyan-500/25">
        <i class="fa-solid fa-robot"></i>
    </div>
    <h3 class="text-xl font-extrabold app-heading-text">Aszinkron AI Feladatíró készen áll!</h3>
    <p class="text-sm app-muted-text leading-relaxed">
        Válaszd ki fent a feladatszámot, az évfolyamot és a témavilágot, majd kattints a <strong>Generálás</strong> gombra!
        A háttérmunkás oldalanként, Cloudflare időtúllépés nélkül készíti el a feladatsort, és automatikusan elmenti a
        <strong>Mentett lapok</strong> közé is.
    </p>
    <div class="pt-1">
        <button type="button" onclick="document.getElementById('worksheet-settings-form')?.requestSubmit();"
                class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white font-extrabold text-sm shadow-xl shadow-cyan-500/25 transition">
            <i class="fa-solid fa-wand-magic-sparkles"></i> AI Feladatsor Generálása Most
        </button>
    </div>
</div>
HTML;

        return ['pages' => [$readyHtml]];
    }
};