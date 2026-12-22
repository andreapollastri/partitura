<?php

use Partitura\Support\Collection;
use Partitura\Support\EconomicsStrings;

?>
<?php

    $enabled = (bool) ($enabled ?? false);
    $account = $account ?? 'NONE';
    $quote = is_array($quote ?? null) ? $quote : [];
    $tax = is_array($tax ?? null) ? $tax : [];
    $saas = is_array($saas ?? null) ? $saas : null;
    $effort = is_array($effort ?? null) ? $effort : [];
    $payback = is_array($payback ?? null) ? $payback : [];
    $packaging = is_array($packaging ?? null) ? $packaging : null;
    $plan = is_array($business_plan ?? null) ? $business_plan : null;
    $maintenance = is_array($maintenance ?? null) ? $maintenance : null;
    $market = is_array($market ?? null) ? $market : ['available' => false];
    $controls = is_array($controls ?? null) ? $controls : [];
    $simulation = is_array($simulation ?? null) ? $simulation : ['active' => false, 'overrides' => []];
    $quoteDoc = is_array($quote_document ?? null) ? $quote_document : [];
    $breakdown = is_array($effort['breakdown'] ?? null) ? $effort['breakdown'] : [];
    $aiWay = is_array($ai ?? null) && is_array($ai['traditional'] ?? null) ? $ai : null;
    $warnings = is_array($effort['warnings'] ?? null) ? $effort['warnings'] : [];

    // The page speaks the PRD language, like the downloadable quote. Only the
    // pricing console stays in English — those are operator controls.
    $lang = (string) ($language ?? 'en');
    $t = fn (string $key, array $replace = []): string => EconomicsStrings::line($lang, $key, $replace);
    $th = fn (string $key, array $replace = []): string => EconomicsStrings::line(
        $lang,
        $key,
        array_map(fn (mixed $value): string => $this->e((string) $value), $replace)
    );

    $currency = $country['currency'] ?? ($profile['currency'] ?? 'EUR');
    $money = fn (mixed $amount): string => $currency.' '.number_format((float) $amount, 0, '.', ',');
    $money2 = fn (mixed $amount): string => $currency.' '.number_format((float) $amount, 2, '.', ',');
    $hours = fn (mixed $value): string => rtrim(rtrim(number_format((float) $value, 1, '.', ','), '0'), '.').'h';
    $plain = fn (mixed $value): string => rtrim(rtrim(number_format((float) $value, 1, '.', ','), '0'), '.');

    $overrides = is_array($simulation['overrides'] ?? null) ? $simulation['overrides'] : [];
    $query = http_build_query($overrides);
    $link = fn (string $route): string => $this->url($route).($query !== '' ? '?'.$query : '');

    $model = (string) ($product['model'] ?? 'fixed');
    $isSaas = $model === 'saas' && $saas !== null;

    $grouped = [];
    foreach (is_array($controls['controls'] ?? null) ? $controls['controls'] : [] as $control) {
        $grouped[$control['group']][] = $control;
    }
    $productControl = null;
    foreach ($grouped['account'] ?? [] as $index => $control) {
        if ($control['key'] === 'product_model') {
            $productControl = $control;
            unset($grouped['account'][$index]);
        }
    }

    // ---- the money, once: every block below reads these ----
    $gross = (float) ($quote['gross'] ?? 0);
    $listPrice = (float) ($quote['list_price'] ?? $gross);
    $labour = (float) ($quote['labor'] ?? 0);
    $overhead = (float) ($quote['overhead'] ?? 0);
    $margin = (float) ($quote['margin'] ?? 0);
    $discount = (float) ($quote['discount'] ?? 0);
    $vat = (float) ($quote['vat'] ?? 0);
    $clientTotal = (float) ($quote['client_total'] ?? $gross);
    $net = (float) ($quote['net_to_owner'] ?? 0);
    $taxes = (float) ($tax['total_tax'] ?? 0);
    $paperwork = (float) ($tax['compliance'] ?? 0);
    $reserve = (float) ($tax['legal_reserve'] ?? 0);
    // What is neither tax, nor paperwork, nor yours: the running costs.
    $running = max(0.0, round($gross - $net - $taxes - $paperwork - $reserve, 2));
    $otherTaxes = (float) ($tax['local_tax'] ?? 0) + (float) ($tax['personal_tax'] ?? 0) + (float) ($tax['dividend_tax'] ?? 0);
    $isLoss = $net <= 0;

    $keepShare = $gross > 0 ? (int) round(max(0.0, $net) / $gross * 100) : 0;
    $taxShare = $gross > 0 ? (int) round($taxes / $gross * 100) : 0;
    $costShare = max(0, 100 - $keepShare - $taxShare);
    $billable = (float) ($quote['billable_hours'] ?? ($effort['billable_hours'] ?? 0));
    $netPerHour = $billable > 0 ? $net / $billable : 0.0;

    // ---- the subscription ----
    $selectedLine = null;
    $lines = is_array($plan['lines'] ?? null) ? $plan['lines'] : [];
    foreach ($lines as $line) {
        if (! empty($line['selected'])) {
            $selectedLine = $line;
        }
    }
    $scenarioName = (string) (is_array($selectedLine) ? ($selectedLine['label'] ?? '') : ($saas['scenario_label'] ?? ''));
    $forecast = is_array($selectedLine['forecast'] ?? null)
        ? $selectedLine['forecast']
        : (is_array($saas['forecast'] ?? null) ? $saas['forecast'] : []);
    $recoveredMonth = is_array($selectedLine) ? ($selectedLine['recovered_month'] ?? null) : null;
    $profitableMonth = is_array($selectedLine) ? ($selectedLine['profitable_month'] ?? null) : null;

    $price = (float) ($saas['price_monthly'] ?? 0);
    $left = (float) ($saas['contribution_per_customer'] ?? 0);
    $support = (float) ($saas['support_per_customer'] ?? 0);
    $fees = max(0.0, round($price - $support - $left, 2));
    $bills = (float) ($saas['fixed_monthly'] ?? 0);
    $hosting = (float) ($saas['infrastructure_monthly'] ?? 0);
    $upkeep = (float) ($quote['maintenance_monthly'] ?? 0);
    $office = max(0.0, round($bills - $hosting - $upkeep, 2));
    $needBills = (int) ($saas['break_even_customers'] ?? 0);
    $needBuild = (int) ($saas['customers_to_recover_12m'] ?? 0);

    $sections = [];
    $number = 0;
?>

<?php if (! $enabled): ?>
    <section class="card empty-card">
        <h2><?= $this->e($t('off.title')) ?></h2>
        <p><?= $th('off.body') ?></p>
        <p><code>php bin/console partitura:settings-set --account=FREELANCE</code><br>
        <code>php bin/console partitura:settings-set --account=COMPANY</code></p>
        <p><?= $th('off.calibrate') ?></p>
    </section>
<?php else: ?>
    <header class="page-head eco-top">
        <div>
            <h2><?= $this->e($t('head.title')) ?></h2>
            <p class="sub"><?= $this->e($t('head.lead')) ?></p>
            <div class="chips">
                <?php if (($quoteDoc['source'] ?? 'template') === 'document'): ?>
                    <span class="chip <?= $this->e(! empty($quoteDoc['stale']) ? 'stale' : 'current') ?>">
                        <?= $this->e($t('head.chip.written')) ?><?= $this->e(! empty($quoteDoc['lang']) ? ' ('.$quoteDoc['lang'].')' : '') ?><?= $this->e(! empty($quoteDoc['stale']) ? ' · '.$t('head.chip.outdated') : '') ?>
                    </span>
                <?php else: ?>
                    <span class="chip"><?= $this->e($t('head.chip.template', ['lang' => $quoteDoc['lang'] ?? 'en'])) ?></span>
                <?php endif ?>
                <span class="chip"><?= $this->e($regime['label'] ?? '') ?> · <?= $this->e($country['name'] ?? '') ?></span>
                <span class="chip"><?= $this->e($t('head.chip.rates', ['year' => $fiscal_year ?? 2026])) ?></span>
            </div>
        </div>
        <div class="page-actions eco-actions">
            <a class="btn" href="<?= $this->e($link('partitura.dashboard.economics.quote')) ?>"><?= $this->icon('download') ?><?= $this->e($t('head.action.quote')) ?></a>
            <a class="btn ghost" href="<?= $this->e($link('partitura.dashboard.economics.report')) ?>"><?= $this->e($t('head.action.report')) ?></a>
        </div>
    </header>

    <?php // ============ THE SHORT ANSWER ============ ?>
    <section class="card eco-answer" aria-labelledby="eco-answer-title">
        <span class="eyebrow" id="eco-answer-title"><?= $this->e($t('answer.eyebrow')) ?></span>
        <p class="eco-answer-lead">
            <?php if ($isSaas): ?>
                <?= $this->e($t('answer.lead.saas', [
                    'price' => $money2($price),
                    'keep' => $money2($left),
                    'bills' => $needBills,
                    'recover' => $needBuild,
                    'build' => $money($gross),
                ])) ?>
            <?php elseif ($model === 'ecommerce'): ?>
                <?= $this->e($t('answer.lead.ecommerce', [
                    'price' => $money($gross),
                    'net' => $money($net),
                    'orders' => number_format((float) ($payback['orders_per_month_to_recover_12m'] ?? 0), 0, '.', ','),
                ])) ?>
            <?php elseif ($model === 'package'): ?>
                <?= $this->e($t('answer.lead.package', [
                    'price' => $money($gross),
                    'net' => $money($net),
                    'licences' => number_format((float) ($payback['licenses_to_recover'] ?? 0), 0, '.', ','),
                    'each' => $money($payback['suggested_license_price'] ?? 0),
                ])) ?>
            <?php else: ?>
                <?= $this->e($t('answer.lead.fixed', [
                    'price' => $money($gross),
                    'net' => $money($net),
                    'months' => $effort['calendar_months'] ?? 0,
                ])) ?>
            <?php endif ?>
        </p>

        <div class="eco-kpis">
            <?php if ($isSaas): ?>
                <div class="eco-kpi">
                    <span class="eco-kpi-label"><?= $this->e($t('kpi.build.label')) ?></span>
                    <span class="eco-kpi-value"><?= $this->e($money($gross)) ?></span>
                    <span class="eco-kpi-sub"><?= $this->e($t('kpi.build.sub')) ?></span>
                </div>
                <div class="eco-kpi k-keep">
                    <span class="eco-kpi-label"><span class="swatch" aria-hidden="true"></span><?= $this->e($t('saas.step.keep')) ?></span>
                    <span class="eco-kpi-value"><?= $this->e($money2($left)) ?></span>
                    <span class="eco-kpi-sub"><?= $this->e($t('kpi.left.sub')) ?></span>
                </div>
                <div class="eco-kpi">
                    <span class="eco-kpi-label"><?= $this->e($t('saas.step.bills')) ?></span>
                    <span class="eco-kpi-value"><?= $this->e(number_format($needBills)) ?></span>
                    <span class="eco-kpi-sub"><?= $this->e($t('kpi.bills.sub')) ?></span>
                </div>
                <div class="<?= $this->classes(['eco-kpi', 'is-good' => $recoveredMonth, 'is-warn' => ! $recoveredMonth]) ?>">
                    <span class="eco-kpi-label"><?= $this->e($t('kpi.back.label')) ?></span>
                    <span class="eco-kpi-value">
                        <?= $this->icon($recoveredMonth ? 'check' : 'info') ?>
                        <?= $this->e($recoveredMonth ? $t('kpi.back.month', ['month' => $recoveredMonth]) : $t('kpi.back.never')) ?>
                    </span>
                    <span class="eco-kpi-sub"><?= $this->e($t('kpi.back.sub', ['scenario' => $scenarioName])) ?></span>
                </div>
            <?php else: ?>
                <div class="eco-kpi">
                    <span class="eco-kpi-label"><?= $this->e($t('kpi.client.label')) ?></span>
                    <span class="eco-kpi-value"><?= $this->e($money($clientTotal)) ?></span>
                    <span class="eco-kpi-sub"><?= $this->e($vat > 0 ? $t('kpi.client.vat', ['price' => $money($gross), 'vat' => $money($vat)]) : $t('kpi.client.novat')) ?></span>
                </div>
                <div class="<?= $this->classes(['eco-kpi', 'k-keep', 'is-warn' => $isLoss]) ?>">
                    <span class="eco-kpi-label"><span class="swatch" aria-hidden="true"></span><?= $this->e($t('kpi.keep.label')) ?></span>
                    <span class="eco-kpi-value"><?= $this->e($money($net)) ?></span>
                    <span class="eco-kpi-sub"><?= $this->e($isLoss ? $t('kpi.keep.loss') : $t('kpi.keep.sub', ['share' => $currency.' '.$keepShare, 'hundred' => $currency.' 100'])) ?></span>
                </div>
                <div class="eco-kpi">
                    <span class="eco-kpi-label"><?= $this->e($t('kpi.time.label')) ?></span>
                    <span class="eco-kpi-value"><?= $this->e($t('kpi.time.value', ['months' => $plain($effort['calendar_months'] ?? 0)])) ?></span>
                    <span class="eco-kpi-sub"><?= $this->e($t('kpi.time.sub', ['hours' => $hours($billable)])) ?> · <?= $this->e($plain($effort['team_size'] ?? 1)) ?> <?= $this->e(((float) ($effort['team_size'] ?? 1)) == 1.0 ? $t('m.delivery.person') : $t('m.delivery.people')) ?></span>
                </div>
                <div class="eco-kpi">
                    <span class="eco-kpi-label"><?= $this->e($t('kpi.upkeep.label')) ?></span>
                    <span class="eco-kpi-value"><?= $this->e($money($quote['maintenance_year'] ?? 0)) ?></span>
                    <span class="eco-kpi-sub"><?= $this->e($t('kpi.upkeep.sub', ['monthly' => $money($quote['maintenance_monthly'] ?? 0)])) ?></span>
                </div>
            <?php endif ?>
        </div>

        <?php if ($aiWay): ?>
            <p class="eco-ai-strip">
                <?= $this->icon('sparkles') ?>
                <span><?= $this->e($t('ai.strip', [
                    'ai_hours' => $hours($aiWay['ai']['hours']),
                    'ai_months' => $plain($aiWay['ai']['calendar_months']),
                    'trad_hours' => $hours($aiWay['traditional']['hours']),
                    'trad_months' => $plain($aiWay['traditional']['calendar_months']),
                    'pct' => $aiWay['saved_pct'],
                ])) ?> <a href="#eco-ai"><?= $this->e($t('ai.title')) ?> →</a></span>
            </p>
        <?php endif ?>
    </section>

    <?php // ============ WHAT TO READ FIRST ============ ?>
    <?php if ($warnings !== [] || ! empty($quote['below_cost'])): ?>
        <div class="banner warn">
            <strong><?= $this->e($t('banner.warnings.title')) ?></strong>
            <ul>
                <?php if (! empty($quote['below_cost'])): ?>
                    <li><?= $this->e($t('banner.below_cost', ['gross' => $money($gross), 'direct' => $money($quote['direct'] ?? 0)])) ?></li>
                <?php endif ?>
                <?php foreach ($warnings as $warning): ?>
                    <li><?= $this->e($warning) ?></li>
                <?php endforeach ?>
            </ul>
        </div>
    <?php endif ?>

    <?php if (($quoteDoc['source'] ?? 'template') === 'document' && ! empty($quoteDoc['stale'])): ?>
        <div class="banner warn">
            <strong><?= $this->e($t('banner.stale.title')) ?></strong>
            <?= $th('banner.stale.body', ['path' => $quoteDoc['path'], 'date' => $quoteDoc['generated_at']]) ?>
        </div>
    <?php endif ?>

    <?php if (empty($profile['configured'])): ?>
        <div class="banner warn">
            <strong><?= $this->e($t('banner.defaults.title')) ?></strong>
            <?= $th('banner.defaults.body', ['country' => $country['name'] ?? $t('banner.defaults.catalogue')]) ?>
        </div>
    <?php endif ?>

    <?php // ============ THE WAY THROUGH THE PAGE ============ ?>
    <nav class="eco-nav" aria-label="<?= $this->e($t('nav.label')) ?>">
        <span class="eyebrow"><?= $this->e($t('nav.label')) ?></span>
        <ul>
            <?php if ($isSaas): ?>
                <li><a href="#eco-subscription"><?= $this->e($t('saas.how.title')) ?></a></li>
            <?php endif ?>
            <?php if ($aiWay): ?>
                <li><a href="#eco-ai"><?= $this->e($t('ai.title')) ?></a></li>
            <?php endif ?>
            <li><a href="#eco-price"><?= $this->e($t('s3.title')) ?></a></li>
            <li><a href="#eco-after"><?= $this->e($t('after.title')) ?></a></li>
            <?php if ($isSaas && $packaging && $plan): ?>
                <li><a href="#eco-plans"><?= $this->e($t('pack.title')) ?></a></li>
            <?php endif ?>
            <li><a href="#eco-hours"><?= $this->e($t('s2.title')) ?></a></li>
            <li><a href="#eco-market"><?= $this->e($t('mkt.title')) ?></a></li>
            <li><a href="#eco-words"><?= $this->e($t('words.title')) ?></a></li>
        </ul>
    </nav>

    <?php // ============ THE PRICING CONSOLE — operator controls, left in English ============ ?>
    <form id="eco-controls" class="card eco-console" method="get" action="<?= $this->e($this->url('partitura.dashboard.economics')) ?>">
        <div class="eco-console-head">
            <div>
                <h3><?= $this->e($t('console.title')) ?></h3>
                <p class="eco-console-hint"><?= $this->e($t('console.hint')) ?></p>
            </div>
            <div class="eco-console-actions">
                <?php if (! empty($simulation['active'])): ?>
                    <span class="chip stale">Simulation · <?= $this->e(count($overrides)) ?> changed</span>
                    <a class="btn ghost small" href="<?= $this->e($this->url('partitura.dashboard.economics')) ?>" data-eco-reset>Reset to profile</a>
                <?php else: ?>
                    <span class="chip live">Saved profile</span>
                <?php endif ?>
                <noscript><button class="btn small" type="submit">Recompute</button></noscript>
            </div>
        </div>

        <?php if ($productControl): ?>
            <div class="eco-console-row">
                <span class="eco-console-title">Sold as</span>
                <div class="eco-toggle">
                    <?php foreach ($productControl['options'] as $option): ?>
                        <label class="<?= $this->classes(['is-on' => (string) $option['value'] === (string) $productControl['value']]) ?>">
                            <input type="radio" name="product_model" value="<?= $this->e($option['value']) ?>"
                                data-eco-default="<?= $this->e($productControl['saved']) ?>"
                                data-eco-help="<?= $this->e($t('models.'.$option['value'])) ?>"
                                <?= $this->attribute('checked', (string) $option['value'] === (string) $productControl['value']) ?>>
                            <span><?= $this->e($option['label']) ?></span>
                        </label>
                    <?php endforeach ?>
                </div>
            </div>
        <?php endif ?>

        <?php foreach (['quote' => 'The quote', 'ai' => 'AI in the work', 'account' => 'Who is selling', 'saas' => 'Subscription'] as $group => $title): ?>
            <?php $fields = $grouped[$group] ?? []; ?>
            <?php if ($fields !== [] && ($group !== 'saas' || $isSaas)): ?>
                <?php if ($group === 'account'): ?>
                <details class="eco-console-group eco-fold" data-fold="console-account">
                    <summary><?= $this->e($title) ?> — country, tax, VAT</summary>
                    <div class="eco-fields">
                <?php else: ?>
                <div class="eco-console-group">
                    <span class="eco-console-title"><?= $this->e($title) ?></span>
                    <div class="eco-fields">
                <?php endif ?>
                        <?php foreach ($fields as $control): ?>
                            <label class="eco-field" title="<?= $this->e($control['hint']) ?>">
                                <span class="eco-field-label">
                                    <?= $this->e($control['label']) ?>
                                    <?php if (! empty($control['overridden'])): ?><b title="Changed for this simulation">•</b><?php endif ?>
                                </span>
                                <select name="<?= $this->e($control['key']) ?>" data-eco-default="<?= $this->e($control['saved']) ?>" data-eco-help="<?= $this->e($control['hint']) ?>">
                                    <?php foreach ($control['options'] as $option): ?>
                                        <option value="<?= $this->e($option['value']) ?>" <?= $this->attribute('selected', (string) $option['value'] === (string) $control['value']) ?>><?= $this->e($option['label']) ?></option>
                                    <?php endforeach ?>
                                </select>
                            </label>
                        <?php endforeach ?>
                    </div>
                <?php if ($group === 'account'): ?>
                </details>
                <?php else: ?>
                </div>
                <?php endif ?>
            <?php endif ?>
        <?php endforeach ?>

        <p class="eco-console-help" data-eco-help-line data-eco-help-idle="<?= $this->e($t('console.help')) ?>" role="status"><?= $this->icon('info') ?><span><?= $this->e($t('console.help')) ?></span></p>
    </form>

    <?php if (! empty($simulation['active'])): ?>
        <div class="banner">
            <strong><?= $this->e($t('banner.simulation.title')) ?></strong>
            <?= $th('banner.simulation.body') ?>
            <pre class="eco-command" data-eco-command><?= $this->e($simulation['command']) ?></pre>
            <button class="btn ghost small" type="button" data-eco-copy>Copy command</button>
        </div>
    <?php endif ?>

    <?php if ($productControl): ?>
        <?php // The four ways a project makes money, and what each one turns on. ?>
        <details class="card panel eco-details eco-models" data-fold="models">
            <summary><?= $this->e($t('models.summary')) ?></summary>
            <p class="hint" style="margin:12px 0 0"><?= $this->e($t('models.intro')) ?></p>
            <dl class="defs" style="margin-top:12px">
                <?php foreach ($productControl['options'] as $option): ?>
                    <div>
                        <dt><?= $this->e($option['label']) ?>
                            <?php if ((string) $option['value'] === (string) $productControl['value']): ?>
                                <span class="chip current"><?= $this->e($t('models.current')) ?></span>
                            <?php endif ?>
                        </dt>
                        <dd><?= $this->e($t('models.'.$option['value'])) ?></dd>
                    </div>
                <?php endforeach ?>
            </dl>
            <p class="hint" style="margin:14px 0 0"><?= $this->e($t('models.footnote')) ?></p>
        </details>
    <?php endif ?>

    <?php // ============ THE SUBSCRIPTION ============ ?>
    <?php if ($isSaas): ?>
        <section class="eco-section" id="eco-subscription">
            <div class="eco-section-head">
                <span class="eco-section-num"><?= $this->e(++$number) ?></span>
                <div>
                    <h3><?= $this->e($t('saas.how.title')) ?></h3>
                    <p><?= $this->e($t('sub.lead')) ?></p>
                </div>
            </div>

            <div class="eco-pair">
                <article class="card panel eco-sum">
                    <header>
                        <span class="eco-step-k">1</span>
                        <div>
                            <h4><?= $this->e($t('sub.one.title')) ?></h4>
                            <p class="hint"><?= $this->e($t('sub.one.lead')) ?></p>
                        </div>
                    </header>
                    <?= $this->include('dashboard/partials/economics-split', [
                        'label' => $t('sub.bar'),
                        'segments' => [
                            ['key' => 'keep', 'label' => $t('saas.step.keep'), 'value' => max(0, $left), 'amount' => $money2($left)],
                            ['key' => 'costs', 'label' => $t('sub.fees').' + '.$t('sub.support'), 'value' => $fees + $support, 'amount' => $money2($fees + $support)],
                        ],
                    ], get_defined_vars()) ?>
                    <?= $this->include('dashboard/partials/economics-receipt', [
                        'caption' => $t('sub.one.title'),
                        'rows' => [
                            ['sign' => '', 'label' => $t('saas.step.price'), 'how' => $t('sub.price.how'), 'amount' => $money2($price)],
                            ['sign' => '−', 'key' => 'costs', 'label' => $t('sub.fees'), 'how' => $t('sub.fees.how', ['pct' => $plain($saas['payment_fee_pct'] ?? 0)]), 'amount' => $money2($fees)],
                            ['sign' => '−', 'key' => 'costs', 'label' => $t('sub.support'), 'how' => $t('sub.support.how'), 'amount' => $money2($support)],
                            ['sign' => '=', 'key' => 'keep', 'label' => $t('saas.step.keep'), 'how' => $t('sub.left.how'), 'amount' => $money2($left), 'result' => true, 'final' => true],
                        ],
                    ], get_defined_vars()) ?>
                </article>

                <article class="card panel eco-sum">
                    <header>
                        <span class="eco-step-k">2</span>
                        <div>
                            <h4><?= $this->e($t('sub.bills.title')) ?></h4>
                            <p class="hint"><?= $this->e($t('sub.bills.lead')) ?></p>
                        </div>
                    </header>
                    <?= $this->include('dashboard/partials/economics-receipt', [
                        'caption' => $t('sub.bills.title'),
                        'rows' => [
                            ['sign' => '', 'label' => $t('sub.hosting'), 'how' => $t('sub.hosting.how'), 'amount' => $money2($hosting)],
                            ['sign' => '+', 'label' => $t('sub.upkeep'), 'how' => $t('sub.upkeep.how', ['pct' => $plain($profile['maintenance_annual_pct'] ?? 15)]), 'amount' => $money2($upkeep)],
                            ['sign' => '+', 'label' => $t('sub.office'), 'how' => $t('sub.office.how'), 'amount' => $money2($office)],
                            ['sign' => '=', 'label' => $t('sub.bills.total'), 'amount' => $money2($bills), 'result' => true, 'final' => true],
                        ],
                    ], get_defined_vars()) ?>
                </article>
            </div>

            <article class="card panel eco-sum">
                <header>
                    <span class="eco-step-k">3</span>
                    <div>
                        <h4><?= $this->e($t('sub.need.title')) ?></h4>
                        <p class="hint"><?= $this->e($t('sub.need.lead')) ?></p>
                    </div>
                </header>
                <div class="eco-needs">
                    <div class="eco-need">
                        <span class="eco-need-value"><?= $this->e(number_format($needBills)) ?> <small><?= $this->e($t('sub.need.unit')) ?></small></span>
                        <strong><?= $this->e($t('saas.step.bills')) ?></strong>
                        <code class="eco-formula"><?= $this->e($t('sub.need.bills.how', ['fixed' => $money2($bills), 'keep' => $money2($left)])) ?></code>
                        <p><?= $this->e($t('sub.need.bills.means')) ?></p>
                    </div>
                    <div class="eco-need">
                        <span class="eco-need-value"><?= $this->e(number_format($needBuild)) ?> <small><?= $this->e($t('sub.need.unit')) ?></small></span>
                        <strong><?= $this->e($t('saas.step.build')) ?></strong>
                        <code class="eco-formula"><?= $this->e($t('sub.need.build.how', ['build' => $money($gross), 'fixed' => $money2($bills), 'keep' => $money2($left)])) ?></code>
                        <p><?= $this->e($t('sub.need.build.means')) ?></p>
                    </div>
                </div>

                <?php if ($selectedLine): ?>
                    <?php
                        $expected = [
                            ['label' => $t('gap.y1'), 'count' => (int) ($selectedLine['customers_m12'] ?? 0)],
                            ['label' => $t('gap.y2'), 'count' => (int) ($selectedLine['customers_m24'] ?? 0)],
                            ['label' => $t('gap.y3'), 'count' => (int) ($selectedLine['customers_m36'] ?? 0)],
                        ];
                        $gapMax = max(1, $needBuild, $needBills, ...array_column($expected, 'count')) * 1.08;
                        $at = fn (float $value): float => round(min(100, $value / $gapMax * 100), 2);
?>
                    <div class="eco-gap">
                        <h5><?= $this->e($t('gap.title')) ?></h5>
                        <p class="hint"><?= $this->e($t('gap.lead', ['scenario' => $scenarioName])) ?></p>
                        <div class="gap-chart" style="--bills: <?= $this->e($at($needBills)) ?>%; --build: <?= $this->e($at($needBuild)) ?>%">
                            <?php // The two marks are named once, by their number; every bar carries both. ?>
                            <ul class="gap-key">
                                <li><span class="gap-tick-key" aria-hidden="true"></span><?= $this->e($t('gap.line.bills', ['count' => number_format($needBills)])) ?></li>
                                <li><span class="gap-tick-key" aria-hidden="true"></span><?= $this->e($t('gap.line.build', ['count' => number_format($needBuild)])) ?></li>
                            </ul>
                            <?php foreach ($expected as $row): ?>
                                <?php
                                    $verdict = match (true) {
                                        $row['count'] >= $needBuild => $t('gap.repaid'),
                                        $row['count'] >= $needBills => $t('gap.covered'),
                                        default => $t('gap.short', ['count' => number_format($needBills - $row['count'])]),
                                    };
?>
                                <div class="gap-row" title="<?= $this->e($row['label']) ?>: <?= $this->e($t('gap.count', ['count' => number_format($row['count'])])) ?> — <?= $this->e($verdict) ?>">
                                    <span class="gap-label"><?= $this->e($row['label']) ?></span>
                                    <span class="gap-track">
                                        <span class="gap-bar" style="width: <?= $this->e($at($row['count'])) ?>%"></span>
                                        <span class="gap-tick is-bills" data-n="<?= $this->e(number_format($needBills)) ?>" aria-hidden="true"></span>
                                        <span class="gap-tick is-build" data-n="<?= $this->e(number_format($needBuild)) ?>" aria-hidden="true"></span>
                                    </span>
                                    <span class="gap-value"><b><?= $this->e($t('gap.count', ['count' => number_format($row['count'])])) ?></b> <small>— <?= $this->e($verdict) ?></small></span>
                                </div>
                            <?php endforeach ?>
                        </div>
                    </div>
                <?php endif ?>
            </article>

            <?php // 4 · when the money comes back ?>
            <?php if ($forecast !== []): ?>
                <?php
                    $series = [];
                    foreach ($lines as $line) {
                        $points = [['month' => 0, 'total' => -1 * (float) ($plan['investment'] ?? $gross)]];
                        foreach (is_array($line['forecast'] ?? null) ? $line['forecast'] : [] as $row) {
                            $points[] = ['month' => (int) $row['month'], 'total' => (float) $row['cumulative']];
                        }
                        $series[] = ['id' => $line['id'], 'label' => $line['label'], 'selected' => ! empty($line['selected']), 'points' => $points];
                    }
                    if ($series === []) {
                        $points = [['month' => 0, 'total' => -1 * $gross]];
                        foreach ($forecast as $row) {
                            $points[] = ['month' => (int) $row['month'], 'total' => (float) $row['cumulative']];
                        }
                        $series[] = ['id' => 'forecast', 'label' => $scenarioName, 'selected' => true, 'points' => $points];
                    }

                    $all = [];
                    foreach ($series as $one) {
                        foreach ($one['points'] as $point) {
                            $all[] = $point['total'];
                        }
                    }
                    $low = min(0.0, ...$all);
                    $high = max(0.0, ...$all);

                    // Round figures on the axis: a step of 1, 2 or 5 times a power of ten.
                    $span = max(1.0, $high - $low);
                    $rough = $span / 4;
                    $power = 10 ** floor(log10($rough));
                    $step = $power * match (true) {
                        $rough / $power <= 1 => 1,
                        $rough / $power <= 2 => 2,
                        $rough / $power <= 5 => 5,
                        default => 10,
                    };
                    $axisLow = floor($low / $step) * $step;
                    $axisHigh = ceil($high / $step) * $step;
                    $axisHigh = $axisHigh === $axisLow ? $axisLow + $step : $axisHigh;
                    $ticks = [];
                    for ($value = $axisLow; $value <= $axisHigh + 0.001; $value += $step) {
                        $ticks[] = round($value, 2);
                    }

                    $px = fn (int $month): float => round($month / 36 * 100, 3);
                    $py = fn (float $value): float => round(($axisHigh - $value) / ($axisHigh - $axisLow) * 100, 3);
                    $trace = fn (array $points): string => implode(' ', array_map(
                        fn (array $point, int $index): string => ($index === 0 ? 'M' : 'L').$px($point['month']).' '.$py($point['total']),
                        $points,
                        array_keys($points)
                    ));
                    $short = function (float $value) use ($currency): string {
                        $abs = abs($value);
                        $text = match (true) {
                            $abs >= 1000000 => rtrim(rtrim(number_format($abs / 1000000, 1, '.', ''), '0'), '.').'M',
                            $abs >= 1000 => rtrim(rtrim(number_format($abs / 1000, 1, '.', ''), '0'), '.').'k',
                            default => number_format($abs, 0, '.', ','),
                        };

                        return ($value < 0 ? '−' : '').$text;
                    };

                    $selectedSeries = (new Collection($series))->firstWhere('selected', true) ?? $series[0];
                    $months = [];
                    $months[] = ['month' => 0, 'customers' => 0, 'income' => $money(0), 'left' => $money(0), 'total' => $money($selectedSeries['points'][0]['total']), 'x' => 0, 'y' => $py($selectedSeries['points'][0]['total'])];
                    foreach ($forecast as $row) {
                        $months[] = [
                            'month' => (int) $row['month'],
                            'customers' => (int) $row['customers'],
                            'income' => $money($row['mrr']),
                            'left' => $money($row['net']),
                            'total' => $money($row['cumulative']),
                            'x' => $px((int) $row['month']),
                            'y' => $py((float) $row['cumulative']),
                        ];
                    }
                    $last = end($forecast);
                    $endTotal = (float) ($last['cumulative'] ?? 0);
                    $pointAt = fn (?int $month): ?array => $month === null ? null : ((new Collection($months))->firstWhere('month', $month));
                    $billsPoint = $pointAt($profitableMonth ? (int) $profitableMonth : null);
                    $backPoint = $pointAt($recoveredMonth ? (int) $recoveredMonth : null);
?>
                <article class="card panel eco-sum">
                    <header>
                        <span class="eco-step-k">4</span>
                        <div>
                            <h4><?= $this->e($t('cash.title')) ?></h4>
                            <p class="hint"><?= $this->e($t('cash.lead')) ?></p>
                        </div>
                    </header>

                    <ul class="cash-legend">
                        <?php foreach ($series as $one): ?>
                            <li class="<?= $this->classes(['is-selected' => $one['selected']]) ?>">
                                <span class="cash-key" aria-hidden="true"></span>
                                <?= $this->e($one['selected'] ? $t('cash.legend.this', ['scenario' => $one['label']]) : $one['label']) ?>
                            </li>
                        <?php endforeach ?>
                    </ul>

                    <?php
                        $tipLabels = [
                            'month' => $t('table.month'),
                            'customers' => $t('cash.tip.customers'),
                            'income' => $t('cash.tip.income'),
                            'left' => $t('cash.tip.left'),
                            'total' => $t('cash.tip.total'),
                            'start' => $t('cash.start'),
                        ];
?>
                    <div class="cash" data-cash data-months="<?= $this->e(json_encode($months)) ?>" data-labels="<?= $this->e(json_encode($tipLabels)) ?>">
                        <div class="cash-y" aria-hidden="true">
                            <span class="cash-unit"><?= $this->e($currency) ?></span>
                            <?php foreach ($ticks as $tick): ?>
                                <span style="top: <?= $this->e($py($tick)) ?>%" class="<?= $this->classes(['is-zero' => (float) $tick === 0.0]) ?>"><?= $this->e((float) $tick === 0.0 ? '0' : $short($tick)) ?></span>
                            <?php endforeach ?>
                        </div>
                        <div class="cash-plot" data-cash-plot tabindex="0" role="img"
                            aria-label="<?= $this->e($t('cash.chart')) ?>. <?= $this->e($t('cash.start')) ?>: <?= $this->e($money($selectedSeries['points'][0]['total'])) ?>. <?= $this->e($t('cash.end')) ?>: <?= $this->e($money($endTotal)) ?>. <?= $this->e($recoveredMonth ? $t('kpi.back.label').': '.$t('plan.month', ['month' => $recoveredMonth]) : $t('kpi.back.label').': '.$t('kpi.back.never')) ?>.">
                            <?php foreach ($ticks as $tick): ?>
                                <span class="<?= $this->classes(['cash-grid', 'is-zero' => (float) $tick === 0.0]) ?>" style="top: <?= $this->e($py($tick)) ?>%"></span>
                            <?php endforeach ?>
                            <span class="cash-zero-label" style="top: <?= $this->e($py(0)) ?>%"><?= $this->e($t('cash.zero')) ?></span>
                            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                                <?php foreach ($series as $one): ?>
                                    <?php if (! $one['selected']): ?>
                                        <path class="cash-line is-other" d="<?= $this->e($trace($one['points'])) ?>"/>
                                    <?php endif ?>
                                <?php endforeach ?>
                                <path class="cash-area" d="<?= $this->e($trace($selectedSeries['points'])) ?> L100 <?= $this->e($py(0)) ?> L0 <?= $this->e($py(0)) ?> Z"/>
                                <path class="cash-line" d="<?= $this->e($trace($selectedSeries['points'])) ?>"/>
                            </svg>
                            <span class="cash-dot is-start" style="left: 0%; top: <?= $this->e($months[0]['y']) ?>%"></span>
                            <?php if ($billsPoint): ?>
                                <span class="cash-dot is-bills" style="left: <?= $this->e($billsPoint['x']) ?>%; top: <?= $this->e($billsPoint['y']) ?>%"></span>
                            <?php endif ?>
                            <?php if ($backPoint): ?>
                                <span class="cash-dot is-back" style="left: <?= $this->e($backPoint['x']) ?>%; top: <?= $this->e($backPoint['y']) ?>%"></span>
                            <?php endif ?>
                            <span class="cash-dot is-end" style="left: 100%; top: <?= $this->e($py($endTotal)) ?>%"></span>
                            <span class="cash-cursor" data-cash-cursor hidden></span>
                            <span class="cash-dot is-cursor" data-cash-dot hidden></span>
                            <div class="cash-tip" data-cash-tip hidden></div>
                        </div>
                        <div class="cash-x" aria-hidden="true">
                            <?php foreach ([0, 6, 12, 18, 24, 30, 36] as $month): ?>
                                <span style="left: <?= $this->e($px($month)) ?>%"><?= $this->e($month) ?></span>
                            <?php endforeach ?>
                        </div>
                        <p class="cash-axis"><?= $this->e($t('cash.axis')) ?></p>
                    </div>
                    <p class="hint cash-hint"><?= $this->e($t('cash.hint')) ?></p>

                    <ol class="cash-story">
                        <li class="is-start">
                            <span class="cash-when"><?= $this->e($t('cash.start')) ?></span>
                            <span><?= $this->e($t('cash.start.text', ['amount' => $money(abs($selectedSeries['points'][0]['total']))])) ?></span>
                        </li>
                        <li class="<?= $this->classes(['is-bills' => $profitableMonth, 'is-never' => ! $profitableMonth]) ?>">
                            <span class="cash-when"><?= $this->e($profitableMonth ? $t('kpi.back.month', ['month' => $profitableMonth]) : '—') ?></span>
                            <span><?= $this->e($profitableMonth ? $t('cash.bills.text') : $t('cash.bills.never')) ?></span>
                        </li>
                        <?php if ($recoveredMonth): ?>
                            <li class="is-back">
                                <span class="cash-when"><?= $this->e($t('kpi.back.month', ['month' => $recoveredMonth])) ?></span>
                                <span><?= $this->e($t('cash.back.text')) ?></span>
                            </li>
                        <?php endif ?>
                        <li class="is-end">
                            <span class="cash-when"><?= $this->e($t('cash.end')) ?></span>
                            <span><?= $this->e($endTotal >= 0 ? $t('cash.end.ahead', ['amount' => $money($endTotal)]) : $t('cash.end.behind', ['amount' => $money(abs($endTotal))])) ?></span>
                        </li>
                    </ol>

                    <details class="eco-fold is-inner" data-fold="months">
                        <summary><?= $this->e($t('show.months')) ?></summary>
                        <div class="table-wrap">
                            <table class="table" style="margin-top:12px">
                                <thead>
                                    <tr>
                                        <th><?= $this->e($t('table.month')) ?></th>
                                        <th class="num"><?= $this->e($t('table.customers')) ?></th>
                                        <th class="num"><?= $this->e($t('table.income')) ?></th>
                                        <th class="num"><?= $this->e($t('table.left')) ?></th>
                                        <th class="num"><?= $this->e($t('table.total')) ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ((new Collection($forecast))->filter(fn (array $row): bool => (int) $row['month'] % 3 === 0 || (int) $row['month'] === 1) as $row): ?>
                                        <tr>
                                            <td><?= $this->e($row['month']) ?></td>
                                            <td class="num"><?= $this->e($row['customers']) ?></td>
                                            <td class="num"><?= $this->e($money($row['mrr'])) ?></td>
                                            <td class="num"><?= $this->e($money($row['net'])) ?></td>
                                            <td class="num"><?= $this->e($money($row['cumulative'])) ?><?= $this->e(! empty($row['recovered']) ? ' ✓' : '') ?></td>
                                        </tr>
                                    <?php endforeach ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                </article>
            <?php endif ?>

            <?php // the three forecasts ?>
            <?php if ($lines !== []): ?>
                <article class="card panel eco-sum">
                    <header>
                        <span class="eco-step-k">5</span>
                        <div>
                            <h4><?= $this->e($t('scen.title')) ?></h4>
                            <p class="hint"><?= $this->e($t('scen.lead')) ?></p>
                        </div>
                    </header>
                    <div class="plan-lines">
                        <?php foreach ($lines as $line): ?>
                            <?php
                                $verdict = match (true) {
                                    ! empty($line['recovered_month']) => ['good', 'check', $t('scen.verdict.back', ['month' => $line['recovered_month']])],
                                    ! empty($line['profitable_month']) => ['mid', 'info', $t('scen.verdict.bills', ['month' => $line['profitable_month']])],
                                    default => ['bad', 'info', $t('scen.verdict.loss')],
                                };
?>
                            <section class="<?= $this->classes(['plan-line', 'is-selected' => ! empty($line['selected'])]) ?>">
                                <div class="tier-head">
                                    <span class="tier-name"><?= $this->e($line['label']) ?></span>
                                    <?php if (! empty($line['selected'])): ?><span class="chip current"><?= $this->e($t('scen.inuse')) ?></span><?php endif ?>
                                </div>
                                <p class="verdict is-<?= $this->e($verdict[0]) ?>"><?= $this->icon($verdict[1]) ?><span><?= $this->e($verdict[2]) ?></span></p>
                                <table class="table">
                                    <tbody>
                                        <tr><th><?= $this->e($t('scen.customers')) ?></th><td class="num"><?= $this->e($line['customers_m12']) ?> · <?= $this->e($line['customers_m24']) ?> · <?= $this->e($line['customers_m36']) ?></td></tr>
                                        <tr><th><?= $this->e($t('scen.arrive')) ?></th><td class="num">+<?= $this->e($plain($line['growth_monthly_pct'])) ?>%</td></tr>
                                        <tr><th><?= $this->e($t('scen.leave')) ?></th><td class="num">−<?= $this->e($plain($line['churn_monthly_pct'])) ?>%</td></tr>
                                        <tr><th><?= $this->e($t('scen.income')) ?></th><td class="num"><?= $this->e($money($line['mrr_m36'])) ?></td></tr>
                                        <tr><th><?= $this->e($t('scen.leads')) ?><small><?= $this->e($t('scen.leads.how', ['pct' => $plain($line['conversion_pct'])])) ?></small></th><td class="num"><?= $this->e(number_format($line['leads_needed'], 0, '.', ',')) ?></td></tr>
                                        <tr class="is-total"><th><?= $this->e($t('scen.cash')) ?></th><td class="num"><strong><?= $this->e($money($line['cumulative_m36'])) ?></strong></td></tr>
                                    </tbody>
                                </table>
                                <?php if (! empty($line['shrinking'])): ?>
                                    <p class="tier-note"><?= $th('plan.shrinking', [
                                        'churn' => $line['churn_monthly_pct'],
                                        'growth' => $line['growth_monthly_pct'],
                                        'target' => $line['target_customers'],
                                    ]) ?></p>
                                <?php endif ?>
                                <?php if (! empty($line['note'])): ?><p class="tier-note"><?= $this->e($line['note']) ?></p><?php endif ?>
                            </section>
                        <?php endforeach ?>
                    </div>
                    <?php if (! empty($plan['notes'])): ?>
                        <p class="disclaimer" style="margin-top:14px"><?php foreach ($plan['notes'] as $note): ?><?= $this->e($note) ?> <?php endforeach ?></p>
                    <?php endif ?>
                </article>
            <?php endif ?>

            <?php // is a customer worth it ?>
            <?php
                $ltv = (float) ($saas['ltv'] ?? 0);
                $cac = (float) ($saas['cac'] ?? 0);
                $ratio = $saas['ltv_cac'] ?? null;
                $stay = ((float) ($saas['churn_monthly_pct'] ?? 0)) > 0 ? (int) round(100 / (float) $saas['churn_monthly_pct']) : 0;
?>
            <?php if ($ltv > 0 && $cac > 0): ?>
                <details class="card eco-fold" data-fold="worth">
                    <summary><?= $this->e($t('worth.title')) ?></summary>
                    <div class="eco-pair" style="margin-top:14px">
                        <div>
                            <?= $this->include('dashboard/partials/economics-receipt', [
                                'caption' => $t('worth.title'),
                                'rows' => [
                                    ['sign' => '', 'label' => $t('worth.brings'), 'how' => $t('worth.brings.how', ['price' => $money2($price), 'months' => $stay]), 'amount' => $money($ltv)],
                                    ['sign' => '÷', 'label' => $t('worth.costs'), 'how' => $t('worth.costs.how'), 'amount' => $money($cac)],
                                    ['sign' => '=', 'label' => $t('worth.ratio', ['one' => $currency.' 1']), 'amount' => $money2((float) $ratio), 'result' => true, 'final' => true],
                                ],
                            ], get_defined_vars()) ?>
                            <p class="<?= $this->classes(['verdict', 'is-good' => (float) $ratio >= 3, 'is-mid' => (float) $ratio < 3]) ?>" style="margin-top:12px"><?= $this->icon((float) $ratio >= 3 ? 'check' : 'info') ?><span><?= $this->e((float) $ratio >= 3 ? $t('worth.ok') : $t('worth.low')) ?></span></p>
                        </div>
                        <?php if (! empty($saas['server_notes'])): ?>
                            <div>
                                <h4><?= $this->e($t('plan.running.title')) ?></h4>
                                <ul class="notes">
                                    <?php foreach ($saas['server_notes'] as $note): ?>
                                        <li><?= $this->e($note) ?></li>
                                    <?php endforeach ?>
                                </ul>
                            </div>
                        <?php endif ?>
                    </div>
                </details>
            <?php endif ?>
        </section>
    <?php endif ?>

    <?php // ============ WITH AI OR THE TRADITIONAL WAY ============ ?>
    <?php if ($aiWay): ?>
        <?php
            $aiTrad = $aiWay['traditional'];
            $aiAi = $aiWay['ai'];
            $aiMax = max(1.0, (float) $aiTrad['hours'], (float) $aiAi['hours']);
            $aiRows = [
                ['label' => $t('ai.row.hours'), 'trad' => $hours($aiTrad['hours']), 'ai' => $hours($aiAi['hours']), 'strong' => true],
                ['label' => $t('ai.row.months'), 'trad' => $t('ai.row.months.value', ['months' => $plain($aiTrad['calendar_months'])]), 'ai' => $t('ai.row.months.value', ['months' => $plain($aiAi['calendar_months'])])],
                ['label' => $t('ai.row.running'), 'trad' => $money($aiTrad['running']), 'ai' => $money($aiAi['running'])],
                ['label' => $t('ai.row.tools'), 'trad' => $t('ai.row.tools.none'), 'ai' => $money($aiAi['tools'])],
                ['label' => $t('ai.row.price'), 'hint' => $t('ai.row.price.hint', ['margin' => $plain($quote['margin_pct'] ?? 0)]), 'trad' => $money($aiTrad['price']), 'ai' => $money($aiAi['price'])],
                ['label' => $t('ai.row.keep'), 'trad' => $money($aiTrad['keep']), 'ai' => $money($aiAi['keep'])],
                ['label' => $t('ai.row.per_hour'), 'trad' => $money2($aiTrad['keep_per_hour']), 'ai' => $money2($aiAi['keep_per_hour']), 'strong' => true],
            ];
?>
        <section class="eco-section" id="eco-ai">
            <div class="eco-section-head">
                <span class="eco-section-num"><?= $this->e(++$number) ?></span>
                <div>
                    <h3><?= $this->e($t('ai.title')) ?></h3>
                    <p><?= $this->e($t('ai.lead')) ?></p>
                </div>
            </div>

            <article class="card panel eco-ai">
                <div class="eco-ai-bars" aria-hidden="true">
                    <div class="eco-ai-bar"><span class="eco-ai-bar-label"><?= $this->e($t('ai.col.traditional')) ?></span><span class="eco-ai-track"><span class="eco-ai-fill trad" style="width: <?= $this->e(round($aiTrad['hours'] / $aiMax * 100, 1)) ?>%"></span></span><span class="eco-ai-bar-value"><?= $this->e($hours($aiTrad['hours'])) ?></span></div>
                    <div class="eco-ai-bar"><span class="eco-ai-bar-label"><?= $this->e($t('ai.col.ai')) ?></span><span class="eco-ai-track"><span class="eco-ai-fill ai" style="width: <?= $this->e(round($aiAi['hours'] / $aiMax * 100, 1)) ?>%"></span></span><span class="eco-ai-bar-value"><?= $this->e($hours($aiAi['hours'])) ?></span></div>
                </div>

                <div class="table-wrap">
                    <table class="table eco-ai-table">
                        <thead>
                            <tr>
                                <th></th>
                                <th class="num"><?= $this->e($t('ai.col.traditional')) ?><small><?= $this->e($t('ai.col.traditional.sub')) ?></small></th>
                                <th class="num"><?= $this->e($t('ai.col.ai')) ?><small><?= $this->e($t('ai.col.ai.sub')) ?></small></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($aiRows as $row): ?>
                                <tr class="<?= $this->classes(['is-strong' => ! empty($row['strong'])]) ?>">
                                    <th><?= $this->e($row['label']) ?><?php if (! empty($row['hint'])): ?><small><?= $this->e($row['hint']) ?></small><?php endif ?></th>
                                    <td class="num"><?= $this->e($row['trad']) ?></td>
                                    <td class="num"><?= $this->e($row['ai']) ?></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                </div>

                <div class="eco-ai-gap">
                    <strong><?= $this->e($t('ai.gap', ['hours' => $hours($aiWay['saved_hours']), 'pct' => $aiWay['saved_pct'], 'months' => $plain($aiWay['saved_months'])])) ?></strong>
                    <span><?= $this->e($t('ai.gap.you', ['ai' => $money2($aiAi['keep_per_hour']), 'trad' => $money2($aiTrad['keep_per_hour'])])) ?></span>
                    <span><?= $this->e($t('ai.gap.client', ['saving' => $money($aiWay['client_saving'])])) ?></span>
                </div>
            </article>

            <article class="card panel eco-ai-basis">
                <header>
                    <h4><?= $this->e($t('ai.basis.title')) ?></h4>
                    <p class="hint"><?= $this->e($t('ai.basis.lead')) ?></p>
                </header>
                <div class="eco-ai-options">
                    <?php foreach (['traditional', 'shared', 'ai'] as $option): ?>
                        <div class="<?= $this->classes(['eco-ai-option', 'is-current' => $aiWay['basis'] === $option]) ?>">
                            <span class="eco-ai-option-name"><?= $this->e($t('ai.basis.'.$option)) ?><?php if ($aiWay['basis'] === $option): ?> <span class="chip current"><?= $this->e($t('ai.basis.current')) ?></span><?php endif ?></span>
                            <span class="eco-ai-option-price"><?= $this->e($money($aiWay['prices'][$option])) ?></span>
                            <span class="hint"><?= $this->e($t('ai.basis.'.$option.'.hint')) ?></span>
                        </div>
                    <?php endforeach ?>
                </div>
            </article>

            <details class="card eco-fold" data-fold="ai-how">
                <summary><?= $this->e($t('ai.how.title')) ?></summary>
                <section class="panel">
                    <p class="hint"><?= $this->e($t('ai.how.lead', ['buffer' => (int) round((($effort['buffer'] ?? 1.15) - 1) * 100)])) ?></p>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr><th><?= $this->e($t('ai.how.th.kind')) ?></th><th class="num"><?= $this->e($t('ai.how.th.traditional')) ?></th><th class="num"><?= $this->e($t('ai.how.th.saving')) ?></th><th class="num"><?= $this->e($t('ai.how.th.ai')) ?></th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($aiWay['kinds'] as $kind): ?>
                                    <tr>
                                        <th><?= $this->e($t('ai.kind.'.$kind['kind'])) ?></th>
                                        <td class="num"><?= $this->e($hours($kind['traditional'])) ?></td>
                                        <td class="num">−<?= $this->e($kind['saving_pct']) ?>%</td>
                                        <td class="num"><?= $this->e($hours($kind['ai'])) ?></td>
                                    </tr>
                                <?php endforeach ?>
                                <tr>
                                    <th><?= $this->e($t('ai.how.review')) ?></th>
                                    <td class="num"><?= $this->e($hours($aiWay['review_hours'])) ?></td>
                                    <td class="num">0%</td>
                                    <td class="num"><?= $this->e($hours($aiWay['review_hours'])) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="hint"><?= $this->e($t('ai.how.level.'.$aiWay['level'])) ?></p>
                    <p class="hint">
                        <?php if (! empty($aiWay['measured'])): ?>
                            <?= $this->e($t('ai.how.measured', [
                                'specs' => $aiWay['measured']['specs'],
                                'logged' => $hours($aiWay['measured']['logged_hours']),
                                'estimate' => $hours($aiWay['measured']['estimate_hours']),
                                'weight' => (int) round($aiWay['measured_weight'] * 100),
                            ])) ?>
                        <?php else: ?>
                            <?= $this->e($t('ai.how.unmeasured')) ?>
                        <?php endif ?>
                    </p>
                    <p class="hint"><?= $this->e($t('ai.how.evidence')) ?></p>
                </section>
            </details>
        </section>
    <?php endif ?>

    <?php // ============ THE PRICE, AND WHERE IT GOES ============ ?>
    <section class="eco-section" id="eco-price">
        <div class="eco-section-head">
            <span class="eco-section-num"><?= $this->e(++$number) ?></span>
            <div>
                <h3><?= $this->e($t('s3.title')) ?></h3>
                <p><?= $this->e($isSaas ? $t('s1.build.note').' ' : '') ?><?= $this->e($t('s3.sub', [
                    'country' => $country['name'] ?? '',
                    'year' => $fiscal_year ?? 2026,
                    'regime' => $regime['label'] ?? $t('s3.regime.fallback'),
                    'account' => strtolower($account),
                ])) ?></p>
            </div>
        </div>

        <div class="eco-pair">
            <article class="card panel eco-sum">
                <header>
                    <div>
                        <h4><?= $this->e($t('s3.build.title')) ?></h4>
                        <p class="hint"><?= $this->e($t('price.lead')) ?></p>
                    </div>
                </header>
                <?= $this->include('dashboard/partials/economics-split', [
                    'label' => $t('price.bar'),
                    'segments' => [
                        ['key' => 'work', 'label' => $t('price.work'), 'value' => $labour, 'amount' => $money($labour)],
                        ['key' => 'costs', 'label' => $t('price.costs'), 'value' => $overhead, 'amount' => $money($overhead)],
                        ['key' => 'margin', 'label' => $t('price.margin'), 'value' => $margin, 'amount' => $money($margin)],
                    ],
                ], get_defined_vars()) ?>
                <?php
                    $priceRows = [
                        ['sign' => '', 'key' => 'work', 'label' => $t('price.work'), 'how' => $t('price.work.how', ['hours' => $hours($billable), 'rate' => $money($quote['hourly_rate'] ?? 0)]), 'amount' => $money($labour)],
                        ['sign' => '+', 'key' => 'costs', 'label' => $t('price.costs'), 'how' => $t('price.costs.how'), 'amount' => $money($overhead)],
                        ['sign' => '+', 'key' => 'margin', 'label' => $t('price.margin'), 'how' => $t('price.margin.how', ['pct' => $plain($quote['margin_pct'] ?? 0)]), 'amount' => $money($margin)],
                    ];

                    if ($discount > 0) {
                        $priceRows[] = ['sign' => '=', 'label' => $t('price.list'), 'amount' => $money($listPrice), 'result' => true];
                        $priceRows[] = ['sign' => '−', 'label' => $t('price.discount'), 'how' => $t('price.discount.how', ['pct' => $plain($quote['discount_pct'] ?? 0)]), 'amount' => $money($discount)];
                    }

                    $priceRows[] = ['sign' => '=', 'label' => $t('m.price.label'), 'how' => $t('price.client.how'), 'amount' => $money($gross), 'result' => true, 'final' => $vat <= 0];

                    if ($vat > 0) {
                        $priceRows[] = ['sign' => '+', 'label' => $t('price.vat'), 'how' => $t('price.vat.how', ['rate' => $plain(((float) ($quote['vat_rate'] ?? 0)) <= 1 ? ((float) ($quote['vat_rate'] ?? 0)) * 100 : ($quote['vat_rate'] ?? 0))]), 'amount' => $money($vat)];
                        $priceRows[] = ['sign' => '=', 'label' => $t('price.total'), 'how' => $t('price.total.how'), 'amount' => $money($clientTotal), 'result' => true, 'final' => true];
                    }
?>
                <?= $this->include('dashboard/partials/economics-receipt', ['caption' => $t('s3.build.title'), 'rows' => $priceRows], get_defined_vars()) ?>
                <?php if ($vat <= 0): ?>
                    <p class="hint eco-after"><?= $this->e($t('price.novat')) ?></p>
                <?php endif ?>
            </article>

            <article class="card panel eco-sum">
                <header>
                    <div>
                        <h4><?= $this->e($t('flow.title')) ?></h4>
                        <p class="hint"><?= $this->e($t('flow.lead')) ?></p>
                    </div>
                </header>
                <?= $this->include('dashboard/partials/economics-split', [
                    'label' => $t('flow.bar'),
                    'segments' => [
                        ['key' => 'keep', 'label' => $t('flow.keep'), 'value' => max(0, $net), 'amount' => $money($net)],
                        ['key' => 'tax', 'label' => $t('flow.tax'), 'value' => $taxes, 'amount' => $money($taxes)],
                        ['key' => 'costs', 'label' => $t('flow.costs.group'), 'value' => $running + $paperwork + $reserve, 'amount' => $money($running + $paperwork + $reserve)],
                    ],
                ], get_defined_vars()) ?>
                <?php
                    $flowRows = [
                        ['sign' => '', 'label' => $t('m.price.label'), 'how' => $t('flow.price.how'), 'amount' => $money($gross)],
                        ['sign' => '−', 'key' => 'costs', 'label' => $t('price.costs'), 'how' => $t('flow.costs.how'), 'amount' => $money($running)],
                        ['sign' => '−', 'key' => 'tax', 'label' => $t('flow.tax'), 'how' => $otherTaxes > 0
                            ? $t('flow.tax.how.other', ['income' => $money($tax['income_tax'] ?? 0), 'social' => $money($tax['social'] ?? 0), 'other' => $money($otherTaxes)])
                            : $t('flow.tax.how', ['income' => $money($tax['income_tax'] ?? 0), 'social' => $money($tax['social'] ?? 0)]), 'amount' => $money($taxes)],
                        ['sign' => '−', 'key' => 'costs', 'label' => $t('flow.paperwork'), 'how' => $t('flow.paperwork.how'), 'amount' => $money($paperwork)],
                    ];

                    if ($reserve > 0) {
                        $flowRows[] = ['sign' => '−', 'key' => 'costs', 'label' => $t('flow.reserve'), 'how' => $t('flow.reserve.how'), 'amount' => $money($reserve)];
                    }

                    $flowRows[] = ['sign' => '=', 'key' => 'keep', 'label' => $t('flow.keep'), 'how' => $t('flow.keep.how'), 'amount' => $money($net), 'result' => true, 'final' => true];
?>
                <?= $this->include('dashboard/partials/economics-receipt', ['caption' => $t('flow.title'), 'rows' => $flowRows], get_defined_vars()) ?>
                <p class="eco-plain">
                    <?php if ($isLoss): ?>
                        <strong><?= $this->e($t('flow.loss')) ?></strong>
                    <?php else: ?>
                        <?= $this->e($t('flow.hundred', [
                            'hundred' => $currency.' 100',
                            'keep' => $currency.' '.$keepShare,
                            'tax' => $currency.' '.$taxShare,
                            'costs' => $currency.' '.$costShare,
                        ])) ?>
                        <?= $this->e($t('flow.hour', ['net' => $money2($netPerHour), 'rate' => $money($quote['hourly_rate'] ?? 0)])) ?>
                    <?php endif ?>
                </p>
            </article>
        </div>

        <details class="card eco-fold" data-fold="tax">
            <summary><?= $this->e($t('show.tax')) ?></summary>
            <section class="panel">
                <h4><?= $this->e($t('s3.tax.title')) ?></h4>
                <p class="hint"><?= $this->e($regime['notes'] ?? $t('s3.tax.fallback')) ?></p>
                <table class="table">
                    <tbody>
                        <tr>
                            <th><?= $this->e($t('s3.tax.taxable')) ?><small><?= $this->e($t('s3.tax.taxable.small')) ?></small></th>
                            <td class="num"><?= $this->e($money($tax['taxable'] ?? 0)) ?></td>
                        </tr>
                        <tr>
                            <th><?= $this->e($t('s3.tax.income')) ?></th>
                            <td class="num"><?= $this->e($money($tax['income_tax'] ?? 0)) ?></td>
                        </tr>
                        <tr>
                            <th><?= $this->e($t('s3.tax.social')) ?><small><?= $this->e($t('s3.tax.social.small')) ?></small></th>
                            <td class="num"><?= $this->e($money($tax['social'] ?? 0)) ?></td>
                        </tr>
                        <?php if ((float) ($tax['local_tax'] ?? 0) > 0): ?>
                            <tr><th><?= $this->e($t('s3.tax.local')) ?></th><td class="num"><?= $this->e($money($tax['local_tax'])) ?></td></tr>
                        <?php endif ?>
                        <?php if ((float) ($tax['dividend_tax'] ?? 0) > 0): ?>
                            <tr><th><?= $this->e($t('s3.tax.dividend')) ?></th><td class="num"><?= $this->e($money($tax['dividend_tax'])) ?></td></tr>
                        <?php endif ?>
                        <?php if ((float) ($tax['legal_reserve'] ?? 0) > 0): ?>
                            <tr><th><?= $this->e($t('s3.tax.reserve')) ?><small><?= $this->e($t('s3.tax.reserve.small')) ?></small></th><td class="num"><?= $this->e($money($tax['legal_reserve'])) ?></td></tr>
                        <?php endif ?>
                        <tr>
                            <th><?= $this->e($t('s3.tax.compliance')) ?><small><?= $this->e($t('s3.tax.compliance.small')) ?></small></th>
                            <td class="num"><?= $this->e($money($tax['compliance'] ?? 0)) ?></td>
                        </tr>
                        <tr class="is-total">
                            <th><?= $this->e($t('s3.tax.total')) ?></th>
                            <td class="num"><strong><?= $this->e($money($tax['total_withheld'] ?? $tax['total_tax'] ?? 0)) ?></strong></td>
                        </tr>
                    </tbody>
                </table>
                <?php if (! empty($alternate) && ($alternate['applicable'] ?? false)): ?>
                    <p class="hint" style="margin:12px 0 0"><?= $this->e($t('s3.tax.alternate', [
                        'account' => strtolower((string) $alternate['account']),
                        'regime' => $alternate['regime'],
                        'net' => $money($alternate['net_to_owner']),
                        'pct' => $alternate['effective_rate_pct'],
                    ])) ?></p>
                <?php endif ?>
            </section>
        </details>
    </section>

    <?php // ============ AFTER DELIVERY ============ ?>
    <section class="eco-section" id="eco-after">
        <div class="eco-section-head">
            <span class="eco-section-num"><?= $this->e(++$number) ?></span>
            <div>
                <h3><?= $this->e($t('after.title')) ?></h3>
                <p><?= $this->e($t('after.lead')) ?></p>
            </div>
        </div>

        <div class="metrics">
            <article class="card metric">
                <div class="metric-label"><?= $this->e($t('m.maint.label')) ?></div>
                <div class="metric-value"><?= $this->e($money($quote['maintenance_year'] ?? 0)) ?></div>
                <div class="metric-sub"><?= $this->e($t('m.maint.sub', ['monthly' => $money($quote['maintenance_monthly'] ?? 0), 'pct' => $profile['maintenance_annual_pct'] ?? 15])) ?></div>
                <div class="metric-hint">
                    <?php if ($maintenance && ! empty($maintenance['adopted'])): ?>
                        <?= $this->e($t('m.maint.hint.adopted', ['pct' => $maintenance['recommended_pct']])) ?>
                    <?php elseif ($maintenance && ! $maintenance['follows_inception']): ?>
                        <?= $th('m.maint.hint.differs', ['pct' => $maintenance['recommended_pct'], 'amount' => $money($maintenance['recommended_annual'] ?? 0)]) ?>
                    <?php else: ?>
                        <?= $this->e($t('m.maint.hint.inline', ['pct' => $maintenance['recommended_pct'] ?? 15])) ?>
                    <?php endif ?>
                </div>
            </article>
            <?php if (($payback['orders_per_month_to_recover_12m'] ?? null) !== null): ?>
                <article class="card metric">
                    <div class="metric-label"><?= $this->e($t('m.orders.label')) ?></div>
                    <div class="metric-value"><?= $this->e(number_format((float) $payback['orders_per_month_to_recover_12m'], 0, '.', ',')) ?></div>
                    <div class="metric-sub"><?= $this->e($t('m.orders.sub')) ?></div>
                    <div class="metric-hint"><?= $this->e($t('m.orders.hint', [
                        'aov' => $money($payback['assumed_aov'] ?? 0),
                        'rate' => $payback['assumed_take_rate_pct'] ?? 0,
                    ])) ?></div>
                </article>
            <?php endif ?>
            <?php if (($payback['licenses_to_recover'] ?? null) !== null): ?>
                <article class="card metric">
                    <div class="metric-label"><?= $this->e($t('m.licences.label')) ?></div>
                    <div class="metric-value"><?= $this->e(number_format((float) $payback['licenses_to_recover'], 0, '.', ',')) ?></div>
                    <div class="metric-sub"><?= $this->e($t('m.licences.sub', ['price' => $money($payback['suggested_license_price'] ?? 0)])) ?></div>
                    <div class="metric-hint"><?= $this->e(($payback['license_price_source'] ?? '') === 'configured_annual_price'
                        ? $t('m.licences.source.configured')
                        : $t('m.licences.source.heuristic')) ?></div>
                </article>
            <?php endif ?>
            <article class="card metric">
                <div class="metric-label"><?= $this->e($t('m.capacity.label')) ?></div>
                <div class="metric-value"><?= $this->e($payback['utilization_pct'] ?? 0) ?>%</div>
                <div class="metric-sub"><?= $this->e($t('m.capacity.sub', ['hours' => $hours($payback['capacity_hours_year'] ?? 0)])) ?></div>
                <div class="bar-track eco-meter" role="img" aria-label="<?= $this->e($payback['utilization_pct'] ?? 0) ?>%"><div class="bar-fill" style="width: <?= $this->e(min(100, (float) ($payback['utilization_pct'] ?? 0))) ?>%"></div></div>
                <div class="metric-hint"><?= $this->e($t('m.capacity.hint')) ?>
                    <?php if (! empty($payback['over_capacity'])): ?><strong><?= $this->e($t('m.capacity.over')) ?></strong><?php endif ?>
                </div>
            </article>
            <article class="card metric">
                <div class="metric-label"><?= $this->e($t('m.annual.label')) ?></div>
                <div class="metric-value"><?= $this->e($money($payback['annual_net_at_capacity'] ?? 0)) ?></div>
                <div class="metric-sub"><?= $this->e($t('m.annual.sub', ['projects' => $payback['projects_per_year'] ?? 0, 'gross' => $money($payback['annual_gross_at_capacity'] ?? 0)])) ?></div>
                <div class="metric-hint"><?= $this->e($t('m.annual.hint')) ?></div>
            </article>
        </div>

        <?php if ($maintenance): ?>
            <details class="card eco-fold" data-fold="maintenance">
                <summary><?= $this->e($t('maint.title')) ?></summary>
                <section class="panel">
                    <p class="hint"><?= $th('maint.hint', [
                        'pct' => $maintenance['recommended_pct'],
                        'amount' => $money($maintenance['recommended_annual'] ?? 0),
                    ]) ?></p>
                    <div class="grid-2">
                        <div>
                            <table class="table">
                                <thead>
                                    <tr><th><?= $this->e($t('maint.th.decided')) ?></th><th class="num"><?= $this->e($t('maint.th.effect')) ?></th></tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th><?= $this->e($t('maint.start')) ?><small><?= $this->e($t('maint.start.small')) ?></small></th>
                                        <td class="num">12%</td>
                                    </tr>
                                    <?php foreach ($maintenance['drivers'] as $driver): ?>
                                        <tr>
                                            <th><?= $this->e($driver['reason']) ?></th>
                                            <td class="num"><?= $this->e($driver['delta'] > 0 ? '+' : '') ?><?= $this->e($driver['delta'] == 0.0 ? '—' : $driver['delta'].'%') ?></td>
                                        </tr>
                                    <?php endforeach ?>
                                    <tr class="is-total">
                                        <th><?= $this->e($t('maint.recommended')) ?></th>
                                        <td class="num"><strong><?= $this->e($maintenance['recommended_pct']) ?>%</strong></td>
                                    </tr>
                                    <tr>
                                        <th><?= $this->e($t('maint.inquote')) ?><small><?= $this->e($maintenance['follows_inception'] ? $t('maint.inquote.matches') : $t('maint.inquote.differs')) ?></small></th>
                                        <td class="num"><?= $this->e($maintenance['configured_pct']) ?>%</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div>
                            <h4><?= $this->e($t('maint.covers.title')) ?></h4>
                            <ul class="notes">
                                <?php foreach ($maintenance['covers'] as $item): ?>
                                    <li><?= $this->e($item) ?></li>
                                <?php endforeach ?>
                            </ul>
                            <?php if (! empty($maintenance['gaps'])): ?>
                                <h4 style="margin-top:16px"><?= $this->e($t('maint.gaps.title')) ?></h4>
                                <ul class="notes">
                                    <?php foreach ($maintenance['gaps'] as $gap): ?>
                                        <li><?= $this->e($gap) ?></li>
                                    <?php endforeach ?>
                                </ul>
                                <p class="hint" style="margin:10px 0 0"><?= $th('maint.gaps.hint') ?></p>
                            <?php endif ?>
                        </div>
                    </div>
                </section>
            </details>
        <?php endif ?>
    </section>

    <?php // ============ THE PLANS ============ ?>
    <?php if ($isSaas && $packaging && $plan): ?>
        <section class="eco-section" id="eco-plans">
            <div class="eco-section-head">
                <span class="eco-section-num"><?= $this->e(++$number) ?></span>
                <div>
                    <h3><?= $this->e($t('pack.title')) ?></h3>
                    <p><?= $this->e($t('pack.sub', [
                        'price' => $money2($packaging['anchor_price'] ?? 0),
                        'source' => ($packaging['source'] ?? 'derived') === 'research'
                            ? $t('pack.source.research')
                            : $t('pack.source.derived'),
                    ])) ?></p>
                </div>
            </div>

            <div class="tiers">
                <?php foreach ($this->loop($packaging['tiers']) as $loop => $tier): ?>
                    <article class="<?= $this->classes(['card', 'tier', 'is-selected' => ! empty($tier['selected'])]) ?>">
                        <div class="tier-head">
                            <span class="tier-name"><?= $this->e($tier['name']) ?></span>
                            <?php if (! empty($tier['selected'])): ?><span class="chip current"><?= $this->e($t('pack.tier.selected')) ?></span><?php endif ?>
                        </div>
                        <div class="tier-price"><?= $this->e($money2($tier['price_monthly'])) ?><small><?= $this->e($t('pack.tier.month')) ?></small></div>
                        <div class="tier-annual"><?= $this->e($t('pack.tier.annual', ['annual' => $money($tier['price_annual']), 'pct' => $tier['annual_discount_pct']])) ?></div>
                        <p class="tier-note"><?= $this->e($tier['note']) ?></p>
                        <table class="table">
                            <tbody>
                                <tr><th><?= $this->e($t('saas.step.keep')) ?><small><?= $this->e($t('kpi.left.sub')) ?></small></th><td class="num"><?= $this->e($money2($tier['contribution_per_customer'])) ?></td></tr>
                                <tr><th><?= $this->e($t('saas.step.bills')) ?></th><td class="num"><?= $this->e($tier['break_even_customers']) ?></td></tr>
                                <tr><th><?= $this->e($t('saas.step.build')) ?></th><td class="num"><?= $this->e($tier['customers_to_recover_12m']) ?></td></tr>
                                <tr><th><?= $this->e($t('pack.tier.share')) ?></th><td class="num"><?= $this->e($tier['share_pct']) ?>%</td></tr>
                            </tbody>
                        </table>
                        <?php if (! empty($tier['features'])): ?>
                            <div class="tier-features">
                                <span><?= $this->e($loop->first ? $t('pack.tier.includes') : $t('pack.tier.includes_more')) ?> <?= $this->e($t('pack.tier.of_backlog', ['count' => $tier['includes'] ?? count($tier['features'])])) ?></span>
                                <ul>
                                    <?php foreach (array_slice($tier['features'], 0, 8) as $feature): ?>
                                        <li><?= $this->e($feature) ?></li>
                                    <?php endforeach ?>
                                    <?php if (count($tier['features']) > 8): ?>
                                        <li class="more"><?= $this->e($t('pack.tier.more', ['count' => count($tier['features']) - 8])) ?></li>
                                    <?php endif ?>
                                </ul>
                            </div>
                        <?php endif ?>
                    </article>
                <?php endforeach ?>
            </div>

            <details class="card eco-fold" data-fold="mix">
                <summary><?= $this->e($t('pack.mix.title')) ?></summary>
                <p class="hint"><?= $th('pack.mix.hint', [
                    'mix' => (new Collection($packaging['tiers']))->map(fn ($tier) => $tier['name'].' '.$tier['share_pct'].'%')->implode(' · '),
                    'arpu' => $money2($packaging['blended_arpu'] ?? 0),
                    'arr' => $money($packaging['blended_arr_per_100'] ?? 0),
                ]) ?></p>
            </details>
        </section>
    <?php endif ?>

    <?php // ============ THE HOURS ============ ?>
    <section class="eco-section" id="eco-hours">
        <div class="eco-section-head">
            <span class="eco-section-num"><?= $this->e(++$number) ?></span>
            <div>
                <h3><?= $this->e($t('s2.title')) ?></h3>
                <p><?= $this->e($t('s2.lead', ['hours' => $hours($effort['billable_hours'] ?? 0)])) ?>
                    <?= $this->e($t('s2.sub', [
                        'source' => $effort['source_label'] ?? 'Backlog',
                        'base' => $hours($effort['base_hours'] ?? 0),
                        'buffer' => (int) round(((float) ($effort['buffer'] ?? 1.15) - 1) * 100),
                        'billable' => $hours($effort['billable_hours'] ?? 0),
                        'hpp' => $effort['hours_per_point'] ?? 4,
                        'calibration' => ($effort['hours_per_point_source'] ?? 'settings') === 'plans'
                            ? $t('s2.calibration.plans')
                            : $t('s2.calibration.settings'),
                    ])) ?></p>
            </div>
        </div>

        <?php
            $byRelease = is_array($effort['by_release'] ?? null) && $effort['by_release'] !== [];
            $groupRows = $byRelease ? $effort['by_release'] : (is_array($effort['by_epic'] ?? null) ? $effort['by_epic'] : []);
            $groupKey = $byRelease ? 'release' : 'epic';
            $groupMax = max(1.0, ...array_map(fn (array $row): float => (float) $row['billable_hours'], $groupRows ?: [['billable_hours' => 1]]));
?>

        <?php if ($groupRows !== []): ?>
            <section class="card panel">
                <h4><?= $this->e($t('s2.group.title.'.$groupKey)) ?></h4>
                <p class="hint"><?= $this->e($t('s2.group.hint')) ?></p>
                <div class="bars">
                    <?php foreach ($groupRows as $row): ?>
                        <div class="bar-row" title="<?= $this->e($row['label']) ?>: <?= $this->e($hours($row['billable_hours'])) ?> · <?= $this->e($money($row['labor'])) ?>">
                            <span class="bar-label"><?= $this->e($row['label']) ?><small><?= $this->e($t('s2.row.delivered', ['done' => $row['done'], 'total' => $row['specs']])) ?> · <?= $this->e($row['points']) ?> <?= $this->e(mb_strtolower($t('s2.th.points'))) ?></small></span>
                            <div class="bar-track"><div class="bar-fill k-work" style="width: <?= $this->e(min(100, (float) $row['billable_hours'] / $groupMax * 100)) ?>%"></div></div>
                            <span class="num"><?= $this->e($hours($row['billable_hours'])) ?> · <?= $this->e($money($row['labor'])) ?></span>
                        </div>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <?php if (is_array($effort['built'] ?? null)): ?>
            <section class="card panel" id="eco-built">
                <h4><?= $this->e($t('s2.built.title')) ?></h4>
                <p class="hint" style="margin:0">
                    <?= $this->e($t('s2.built.line', [
                        'specs' => $effort['built']['specs'] ?? 0,
                        'quoted' => $hours($effort['built']['quoted_hours'] ?? 0),
                        'build' => $effort['built']['build_display'] ?? '',
                    ])) ?>
                    <a href="<?= $this->e($this->url('partitura.dashboard.usage')) ?>#actuals-panel"><?= $this->e($t('s2.built.link')) ?></a>
                </p>
            </section>
        <?php endif ?>

        <details class="card eco-fold" data-fold="hours">
            <summary><?= $this->e($t('show.hours')) ?></summary>
            <section class="panel">
                <h4><?= $this->e($t('s2.story.title')) ?></h4>
                <?php if ($breakdown === []): ?>
                    <p class="hint" style="margin:0"><?= $th('s2.story.empty', [
                        'kind' => $inception['project_kind'] ?? $t('s2.story.kind_unset'),
                        'target' => $inception['delivery_target'] ?? $t('s2.story.target_unset'),
                        'type' => $inception['website_type'] ?? $t('s2.story.type_unset'),
                    ]) ?></p>
                <?php else: ?>
                    <p class="hint"><?= $this->e($t('s2.story.hint')) ?></p>
                    <div class="scroll-y">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th><?= $this->e($t('s2.th.story')) ?></th>
                                    <th><?= $this->e($t('s2.th.status')) ?></th>
                                    <th><?= $this->e($t('s2.th.from')) ?></th>
                                    <th class="num"><?= $this->e($t('s2.th.points')) ?></th>
                                    <th class="num"><?= $this->e($t('s2.th.hours')) ?></th>
                                    <th class="num"><?= $this->e($t('s2.th.labour')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($breakdown as $row): ?>
                                    <tr>
                                        <td><strong><?= $this->e($row['code'] ?? '') ?></strong> — <?= $this->e($row['title'] ?? '') ?>
                                            <?php if (! empty($row['epic']) || ! empty($row['release'])): ?>
                                                <small style="display:block;color:var(--muted-foreground)"><?= $this->e(trim(($row['epic'] ?? '').(! empty($row['epic']) && ! empty($row['release']) ? ' · ' : '').($row['release'] ?? ''))) ?></small>
                                            <?php endif ?>
                                        </td>
                                        <td><?= $this->e($row['status'] ?? '') ?></td>
                                        <td>
                                            <?php if (($row['from'] ?? '') === 'plan'): ?>
                                                <span class="tag plan"><?= $this->e($t('s2.tag.plan')) ?></span>
                                            <?php elseif (($row['from'] ?? '') === 'points'): ?>
                                                <span class="tag points"><?= $this->e($t('s2.tag.points')) ?></span>
                                            <?php else: ?>
                                                <span class="tag unsized"><?= $this->e($t('s2.tag.unsized')) ?></span>
                                            <?php endif ?>
                                        </td>
                                        <td class="num"><?= $this->e($row['points'] ?? 0) ?></td>
                                        <td class="num"><?= $this->e($hours($row['hours'] ?? 0)) ?></td>
                                        <td class="num"><?= $this->e($money(((float) ($row['hours'] ?? 0)) * ((float) ($effort['buffer'] ?? 1.15)) * ((float) ($quote['hourly_rate'] ?? 0)))) ?></td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                            <tfoot>
                                <tr class="is-total">
                                    <th colspan="4"><?= $this->e($t('s2.total')) ?></th>
                                    <td class="num"><strong><?= $this->e($hours($effort['billable_hours'] ?? 0)) ?></strong></td>
                                    <td class="num"><strong><?= $this->e($money($quote['labor'] ?? 0)) ?></strong></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                <?php endif ?>
            </section>
        </details>
    </section>

    <?php // ============ THE MARKET ============ ?>
    <section class="eco-section" id="eco-market">
        <div class="eco-section-head">
            <span class="eco-section-num"><?= $this->e(++$number) ?></span>
            <div>
                <h3><?= $this->e($t('mkt.title')) ?></h3>
                <p><?= $this->e(! empty($market['available']) ? $t('mkt.sub.available') : $t('mkt.sub.missing')) ?></p>
            </div>
        </div>

        <?php if (empty($market['available'])): ?>
            <section class="card panel">
                <h4><?= $this->e($t('mkt.none.title')) ?></h4>
                <p class="hint" style="margin:0"><?= $this->e($market['hint'] ?? '') ?></p>
            </section>
        <?php else: ?>
            <?php if (! empty($market['stale'])): ?>
                <div class="banner warn">
                    <strong><?= $this->e($t('mkt.stale.title')) ?></strong>
                    <?= $th('mkt.stale.body', ['path' => $market['path'], 'date' => $market['researched_at']]) ?>
                </div>
            <?php endif ?>

            <div class="grid-2">
                <section class="card panel">
                    <h4><?= $this->e($t('mkt.competitors.title')) ?></h4>
                    <p class="hint">
                        <?= $this->e($market['sector'] ?? $t('mkt.sector.unset')) ?><?= $this->e(! empty($market['segment']) ? ' · '.$market['segment'] : '') ?>.
                        <?php if (($market['trend']['direction'] ?? null) !== null): ?>
                            <?= $th('mkt.trend', [
                                'direction' => $t('mkt.trend.'.$market['trend']['direction']),
                                'up' => $market['trend']['up'],
                                'flat' => $market['trend']['flat'],
                                'down' => $market['trend']['down'],
                                'average' => ($market['trend']['average_change_pct'] ?? null) !== null
                                    ? $t('mkt.trend.average', ['pct' => $market['trend']['average_change_pct']])
                                    : '',
                            ]) ?>
                        <?php endif ?>
                    </p>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr><th><?= $this->e($t('mkt.th.product')) ?></th><th><?= $this->e($t('mkt.th.plan')) ?></th><th class="num"><?= $this->e($t('mkt.th.price')) ?></th><th class="num"><?= $this->e($t('mkt.th.trend')) ?></th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($market['competitors'] as $competitor): ?>
                                    <tr>
                                        <th>
                                            <?php if (! empty($competitor['url'])): ?>
                                                <a href="<?= $this->e($competitor['url']) ?>" rel="noreferrer noopener" target="_blank"><?= $this->e($competitor['name']) ?></a>
                                            <?php else: ?>
                                                <?= $this->e($competitor['name']) ?>
                                            <?php endif ?>
                                            <?php if (! empty($competitor['notes'])): ?><small><?= $this->e($competitor['notes']) ?></small><?php endif ?>
                                        </th>
                                        <td><?= $this->e($competitor['plan'] ?? '—') ?></td>
                                        <td class="num"><?= $this->e(($competitor['price_monthly'] ?? null) !== null ? ($competitor['currency'] ?? $currency).' '.number_format((float) $competitor['price_monthly'], 0, '.', ',') : '—') ?></td>
                                        <td class="num">
                                            <?php if (($competitor['trend'] ?? null) === 'up'): ?>
                                                <span class="trend up">▲ <?= $this->e($competitor['change_pct'] !== null ? $competitor['change_pct'].'%' : $t('mkt.trend.up')) ?></span>
                                            <?php elseif (($competitor['trend'] ?? null) === 'down'): ?>
                                                <span class="trend down">▼ <?= $this->e($competitor['change_pct'] !== null ? $competitor['change_pct'].'%' : $t('mkt.trend.down')) ?></span>
                                            <?php elseif (($competitor['trend'] ?? null) === 'flat'): ?>
                                                <span class="trend">— <?= $this->e($t('mkt.trend.flat')) ?></span>
                                            <?php else: ?>
                                                —
                                            <?php endif ?>
                                        </td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card panel">
                    <h4><?= $this->e($t('mkt.position.title')) ?></h4>
                    <?php $position = $packaging['positioning'] ?? null; ?>
                    <?php if ($position): ?>
                        <p class="hint"><?= $this->e($t('mkt.position.hint', [
                            'tier' => $plan['tier_name'] ?? $t('mkt.position.selected'),
                            'price' => $money2($plan['price_monthly'] ?? ($packaging['anchor_price'] ?? 0)),
                            'count' => $position['competitors'],
                        ])) ?></p>
                        <table class="table">
                            <tbody>
                                <tr><th><?= $this->e($t('mkt.position.cheaper')) ?></th><td class="num"><?= $this->e($position['cheaper_than_us']) ?></td></tr>
                                <tr><th><?= $this->e($t('mkt.position.pricier')) ?></th><td class="num"><?= $this->e($position['pricier_than_us']) ?></td></tr>
                                <tr><th><?= $this->e($t('mkt.position.range')) ?></th><td class="num"><?= $this->e($money($position['min'])) ?> – <?= $this->e($money($position['max'])) ?></td></tr>
                                <tr><th><?= $this->e($t('mkt.position.median')) ?></th><td class="num"><?= $this->e($money($position['median'])) ?></td></tr>
                                <tr class="is-total"><th><?= $this->e($t('mkt.position.vs')) ?></th><td class="num"><strong><?= $this->e(($position['delta_vs_median_pct'] ?? 0) > 0 ? '+' : '') ?><?= $this->e($position['delta_vs_median_pct'] ?? 0) ?>%</strong></td></tr>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="hint"><?= $this->e($t('mkt.position.none')) ?></p>
                    <?php endif ?>
                    <?php if (! empty($market['summary'])): ?><p class="hint" style="margin-top:14px"><?= $this->e($market['summary']) ?></p><?php endif ?>
                    <?php if (! empty($market['risks'])): ?>
                        <h4 style="margin-top:16px"><?= $this->e($t('mkt.risks')) ?></h4>
                        <ul class="notes">
                            <?php foreach ($market['risks'] as $risk): ?><li><?= $this->e($risk) ?></li><?php endforeach ?>
                        </ul>
                    <?php endif ?>
                    <?php if (! empty($market['sources'])): ?>
                        <p class="hint" style="margin-top:14px;margin-bottom:0"><?= $this->e($t('mkt.sources', ['list' => implode(' · ', $market['sources'])])) ?></p>
                    <?php endif ?>
                </section>
            </div>
        <?php endif ?>
    </section>

    <?php // ============ THE WORDS ============ ?>
    <section class="eco-section" id="eco-words">
        <div class="eco-section-head">
            <span class="eco-section-num"><?= $this->e(++$number) ?></span>
            <div>
                <h3><?= $this->e($t('words.title')) ?></h3>
                <p><?= $this->e($t('words.lead')) ?></p>
            </div>
        </div>

        <?php
            $words = [
                ['vat', [], $vat > 0 ? $money($vat) : $t('kpi.client.novat')],
                ['margin', [], $money($margin).' · '.$plain($quote['margin_pct'] ?? 0).'%'],
                ['net', [], $money($net)],
            ];

            if ($isSaas) {
                $words[] = ['fixed', [], $money2($bills)];
                $words[] = ['mrr', [], $money($saas['mrr_at_planning'] ?? 0).' · '.$money($saas['arr_at_planning'] ?? 0)];
                $words[] = ['churn', [
                    'pct' => $saas['churn_monthly_pct'] ?? 4,
                    'months' => ((float) ($saas['churn_monthly_pct'] ?? 4)) > 0 ? (int) round(100 / (float) ($saas['churn_monthly_pct'] ?? 4)) : 0,
                ], $plain($saas['churn_monthly_pct'] ?? 0).'%'];
                $words[] = ['contribution', [], $money2($left)];
                $words[] = ['breakeven', [], number_format($needBills)];
                $words[] = ['ltv', [], ($saas['ltv_cac'] ?? null) !== null ? $plain($saas['ltv_cac']).'×' : '—'];
            }

            $words[] = ['personmonths', [], $plain($effort['person_months'] ?? 0)];
?>
        <dl class="card panel eco-words">
            <?php foreach ($words as [$word, $replace, $here]): ?>
                <div>
                    <dt><?= $this->e($t('words.'.$word)) ?></dt>
                    <dd><?= $this->e($t('words.'.$word.'.def', $replace)) ?> <span class="eco-here"><?= $this->e($t('words.here', ['value' => $here])) ?></span></dd>
                </div>
            <?php endforeach ?>
            <?php if ($aiWay): ?>
                <div>
                    <dt><?= $this->e($t('ai.words.traditional')) ?></dt>
                    <dd><?= $this->e($t('ai.words.traditional.body')) ?> <span class="eco-here"><?= $this->e($t('words.here', ['value' => $hours($aiWay['traditional']['hours'])])) ?></span></dd>
                </div>
                <div>
                    <dt><?= $this->e($t('ai.words.ai')) ?></dt>
                    <dd><?= $this->e($t('ai.words.ai.body')) ?> <span class="eco-here"><?= $this->e($t('words.here', ['value' => $hours($aiWay['ai']['hours'])])) ?></span></dd>
                </div>
            <?php endif ?>
        </dl>
    </section>

    <?php // ============ INPUTS ============ ?>
    <details class="card panel eco-details" data-fold="inputs">
        <summary><?= $this->e($t('inputs.profile.title')) ?></summary>
        <div style="margin-top:14px">
            <div class="chips">
                <span class="chip current"><?= $this->e($account) ?></span>
                <span class="chip current"><?= $this->e($country['code'] ?? '') ?></span>
                <span class="chip current"><?= $this->e($regime['id'] ?? '') ?></span>
                <span class="chip"><?= $this->e($money($profile['hourly_rate'] ?? 0)) ?>/h</span>
                <span class="chip"><?= $this->e($t('inputs.chip.margin', ['pct' => $profile['margin_target_pct'] ?? 0])) ?></span>
                <span class="chip"><?= $this->e($t('inputs.chip.discount', ['pct' => $profile['discount_pct'] ?? 0])) ?></span>
                <span class="chip"><?= $this->e($t('inputs.chip.team', ['count' => $profile['team_size'] ?? 1])) ?></span>
                <span class="chip"><?= $this->e($t('inputs.chip.overhead', ['amount' => $money($profile['overhead_monthly'] ?? 0)])) ?></span>
            </div>
            <p class="hint">
                <?= $this->e($t('inputs.profile_path')) ?>: <code><?= $this->e($path ?? '.partitura/economics.yaml') ?></code><br>
                <?= $this->e($t('inputs.snapshot_path')) ?>: <code><?= $this->e($snapshot_path ?? '.partitura/economics.snapshot.yaml') ?></code><br>
                <?= $this->e($t('inputs.market_path')) ?>: <code><?= $this->e($market['path'] ?? '.partitura/economics.market.yaml') ?></code><br>
                <?= $this->e($t('inputs.quote_path')) ?>:
                <?php if (($quoteDoc['source'] ?? 'template') === 'document'): ?>
                    <code><?= $this->e($quoteDoc['path']) ?></code><?= $this->e(! empty($quoteDoc['stale']) ? ' · '.$t('head.chip.outdated') : '') ?>
                <?php else: ?>
                    <?= $this->e($t('inputs.template', ['lang' => $quoteDoc['lang'] ?? 'en'])) ?>
                <?php endif ?>
            </p>
            <?php if (! empty($simulation['active'])): ?>
                <p class="hint"><?= $this->e($t('inputs.simulation')) ?></p>
            <?php endif ?>
        </div>
    </details>

    <p class="disclaimer"><?= $this->e($disclaimer ?? '') ?> <?= $this->e($t('footer.disclaimer', ['year' => $fiscal_year ?? 2026])) ?></p>
<?php endif ?>
