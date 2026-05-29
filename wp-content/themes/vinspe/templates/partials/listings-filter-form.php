<?php

declare(strict_types=1);

/**
 * Filter form partial — shared between sidebar and drawer.
 * Expects $filterFormId, $filters, $genres, $countries, $activeTab to be set by the caller.
 */

$filterFormId = $filterFormId ?? 'filter-form';
$filters      = $filters      ?? [];
$genres       = $genres       ?? [];
$countries    = $countries    ?? [];
$activeTab    = $activeTab    ?? 'recentes';

$genreSlug  = (string) ($filters['genre']      ?? '');
$countryVal = (string) ($filters['country']    ?? '');
$yearVal    = (string) ($filters['year']       ?? '');
$ratingVal  = (string) ($filters['min_rating'] ?? '');
$isEn = vinspe_lang() === 'en';
?>

<form
    class="filter-form"
    id="<?php echo esc_attr($filterFormId); ?>"
    method="get"
    action="<?php echo esc_url(vinspe_url('/videoclipes')); ?>"
    aria-label="<?php echo esc_attr($isEn ? 'Filter music videos' : 'Filtrar videoclipes'); ?>"
    data-filter-form
>
    <input type="hidden" name="tab" value="<?php echo esc_attr($activeTab); ?>">

    <h2 class="filter-form__title"><?php echo esc_html($isEn ? 'Filter' : 'Filtrar'); ?></h2>

    <!-- Gênero -->
    <fieldset class="filter-form__group">
        <legend class="filter-form__legend"><?php echo esc_html($isEn ? 'Genre' : 'Gênero'); ?></legend>
        <select name="genre" id="filter-genre" class="filter-form__select" data-filter-field="genre">
            <option value=""><?php echo esc_html($isEn ? 'All genres' : 'Todos os gêneros'); ?></option>
            <?php foreach ($genres as $g) : ?>
                <option value="<?php echo esc_attr($g->slug); ?>" data-term-id="<?php echo esc_attr((string) $g->term_id); ?>" <?php selected($genreSlug, $g->slug); ?>>
                    <?php echo esc_html($g->name); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </fieldset>

    <!-- País -->
    <fieldset class="filter-form__group">
        <legend class="filter-form__legend"><?php echo esc_html($isEn ? 'Country' : 'País'); ?></legend>
        <select name="country" id="filter-country" class="filter-form__select" data-filter-field="country">
            <option value=""><?php echo esc_html($isEn ? 'All countries' : 'Todos os países'); ?></option>
            <?php foreach ($countries as $c) : ?>
                <option value="<?php echo esc_attr($c->code); ?>" <?php selected($countryVal, $c->code); ?>>
                    <?php echo esc_html($c->name_pt_br ?? $c->code); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </fieldset>

    <!-- Década / Ano -->
    <fieldset class="filter-form__group">
        <legend class="filter-form__legend"><?php echo esc_html($isEn ? 'Year / Decade' : 'Ano / Década'); ?></legend>
        <div class="filter-form__decades">
            <?php
            $decades = [1980, 1990, 2000, 2010, 2020];
            foreach ($decades as $d) :
                $decadeLabel = $d . 's';
                $isActive    = ($yearVal !== '' && (int) $yearVal >= $d && (int) $yearVal < $d + 10);
            ?>
            <button
                type="button"
                class="filter-form__decade-chip<?php echo $isActive ? ' is-active' : ''; ?>"
                data-decade="<?php echo esc_attr((string) $d); ?>"
                aria-pressed="<?php echo $isActive ? 'true' : 'false'; ?>"
            ><?php echo esc_html($decadeLabel); ?></button>
            <?php endforeach; ?>
        </div>
        <input
            type="number"
            id="filter-year"
            name="year"
            class="filter-form__input"
            min="1960"
            max="<?php echo esc_attr((string) date('Y')); ?>"
            value="<?php echo esc_attr($yearVal); ?>"
            placeholder="<?php echo esc_attr($isEn ? 'Exact year (e.g. 2019)' : 'Ano exato (ex: 2019)'); ?>"
            data-filter-field="year"
        >
    </fieldset>

    <!-- Nota mínima -->
    <fieldset class="filter-form__group">
        <legend class="filter-form__legend">
            <?php echo esc_html($isEn ? 'Min. rating' : 'Nota mínima'); ?>
            <output class="filter-form__range-output" id="filter-rating-output" for="filter-rating">
                <?php echo $ratingVal !== '' ? esc_html($ratingVal) : esc_html($isEn ? 'Any' : 'Qualquer'); ?>
            </output>
        </legend>
        <input
            type="range"
            id="filter-rating"
            name="min_rating"
            class="filter-form__range"
            min="0"
            max="10"
            step="0.5"
            value="<?php echo esc_attr($ratingVal !== '' ? $ratingVal : '0'); ?>"
            aria-label="<?php echo esc_attr($isEn ? 'Min. rating' : 'Nota mínima'); ?>"
            aria-valuemin="0"
            aria-valuemax="10"
            aria-valuenow="<?php echo esc_attr($ratingVal !== '' ? $ratingVal : '0'); ?>"
            data-filter-field="min_rating"
        >
    </fieldset>

    <!-- Apenas avaliados -->
    <fieldset class="filter-form__group filter-form__group--toggle">
        <label class="filter-form__toggle-label">
            <input
                type="checkbox"
                name="only_rated"
                value="1"
                class="filter-form__toggle-input"
                data-filter-field="only_rated"
                <?php checked(($filters['only_rated'] ?? ''), '1'); ?>
            >
            <span class="filter-form__toggle-track"></span>
            <span class="filter-form__toggle-text"><?php echo esc_html($isEn ? 'Rated only' : 'Só com avaliações'); ?></span>
        </label>
    </fieldset>

    <div class="filter-form__actions">
        <button type="submit" class="btn btn--primary filter-form__submit">
            <?php echo esc_html($isEn ? 'Apply' : 'Aplicar'); ?>
        </button>
        <a href="<?php echo esc_url(vinspe_url('/videoclipes') . ($activeTab !== 'recentes' ? '?tab=' . $activeTab : '')); ?>" class="btn btn--ghost filter-form__reset" data-filter-reset>
            <?php echo esc_html($isEn ? 'Clear' : 'Limpar'); ?>
        </a>
    </div>

</form>
