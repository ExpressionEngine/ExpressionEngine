<?php
$section = ee()->uri->segment(2);

if (! empty($section) && $section != 'homepage') {
    return;
}

$site_date = ee()->localize->format_date('%Y-%m-%d', isset($_SERVER['REQUEST_TIME']) ? $_SERVER['REQUEST_TIME'] : time(), ee()->config->item('default_site_timezone') ?: 'UTC');
?>

<?php if ($site_date >= '2027-01-01' && $site_date < '2027-03-01') : ?>
    <section aria-labelledby="ee6-end-of-life-title" style="display: flex; align-items: center; gap: 14px; margin: 0 40px 20px; padding: 15px 20px; border: 1px solid var(--ee-warning); border-radius: 6px; background: var(--ee-warning-light); color: var(--ee-text-primary);">
        <i class="fas fa-exclamation-circle fa-fw" aria-hidden="true" style="color: var(--ee-warning-dark);"></i>
        <div>
            <h2 id="ee6-end-of-life-title" style="margin: 0; font-size: 1rem;">ExpressionEngine 6 has reached end of life</h2>
            <div>It will no longer receive updates of any kind, including security updates. Upgrade to a supported version as soon as possible.</div>
        </div>
    </section>
<?php endif; ?>

<?php if ($site_date >= '2027-03-01') : ?>
    <aside aria-labelledby="ee6-overview-security-title" style="margin: 0 40px 20px; padding: 15px 20px; border: 1px solid var(--ee-error); border-radius: 6px; background: var(--ee-error-light); color: var(--ee-text-primary);">
        <h2 id="ee6-overview-security-title" style="margin: 0 0 4px; font-size: 1rem;">You are no longer running a secure version of ExpressionEngine</h2>
        <div>Upgrade to a supported version as soon as possible.</div>
        <div>
            Talk with your developer or one of our
            <a href="https://expressionengine.com/partners" target="_blank" rel="noopener noreferrer" style="color: inherit; text-decoration: underline;">Trusted ExpressionEngine Partners</a>
            about your upgrade options.
        </div>
    </aside>
<?php endif; ?>

<?php if (ee()->session->getMember()->dismissed_banner != 'y') : ?>
    <div class="upgrade-success-banner__wrapper" style="background-image: url('<?= URL_THEMES ?>asset/img/ee-pro-promo-banner-bg@2x.png');">
        <a href="<?= DOC_URL . 'installation/changelog.html#version-' . str_replace('.', '', APP_VER) ?>" class="upgrade-success-banner__title" target="_blank">&#127881; ExpressionEngine <strong><?=APP_VER?></strong></a>
        <a href="<?= DOC_URL . 'installation/changelog.html#version-' . str_replace('.', '', APP_VER) ?>" class="upgrade-success-banner__title-link" target="_blank"><i class="fas fa-clipboard"></i> Release Notes&hellip;</a>

        <!-- Change number of blurb columns via inline grid style below IF less than 3 blurbs: -->
        <div class="upgrade-success-banner__blurb-wrapper" style="grid-template-columns: repeat(3, 1fr);">

            <a href="https://expressionengine.com/blog/expressionengine-6-end-of-life-is-coming-plan-your-upgrade-now" class="upgrade-success-banner__blurb" target="_blank">
                <i class="fas fa-exclamation-triangle fa-fw"></i>
                <h6>ExpressionEngine 6 End of Life</h6>
                <p>December 31, 2026 marks the end of support for ExpressionEngine 6. See how to plan your upgrade to the latest version of ExpressionEngine. <span class="upgrade-success-banner__blurb-learn">Find out more&hellip;</span></p>
            </a>
            <a href="https://expressionengine.com/blog/expressionengine-7.6.0" class="upgrade-success-banner__blurb" target="_blank">
                <i class="fas fa-star fa-fw"></i>
                <h6>ExpressionEngine 7.6.0 is Available</h6>
                <p>ExpressionEngine 7.6.0 adds a high-contrast Control Panel theme, a one-click URL title refresh, and PHP 8.6 support. <span class="upgrade-success-banner__blurb-learn">Find out more&hellip;</span></p>
            </a>
            <a href="https://expressionengine.com/blog/expressionengine-6.4-7.2" class="upgrade-success-banner__blurb" target="_blank">
                <i class="fas fa-folder-open fa-fw"></i>
                <h6>Welcome to ExpressionEngine 6.4</h6>
                <p>ExpressionEngine 6.4 brings with it the LARGE performance scope originally included in the ExpressionEngine 7.0 release. <span class="upgrade-success-banner__blurb-learn">Find out more&hellip;</span></p>
            </a>
        </div>
        <a href="<?= ee('CP/URL')->make('homepage/dismissBanner')->compile(); ?>" class="banner-dismiss"><span class="sr-only"><?=lang('close_banner')?></span></a>
    </div>
<?php endif; ?>
