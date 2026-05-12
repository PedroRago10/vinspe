<?php

declare(strict_types=1);
?>
<div class="modal" id="vinspe-modal" aria-hidden="true">
    <div class="modal__dialog" role="dialog" aria-modal="true" aria-labelledby="vinspe-modal-title">
        <div class="review-card">
            <div class="review-card__header">
                <h2 id="vinspe-modal-title"><?php esc_html_e('Vinspe', 'vinspe'); ?></h2>
                <button class="btn-icon modal__close" type="button" data-modal-close aria-label="<?php esc_attr_e('Fechar', 'vinspe'); ?>">×</button>
            </div>
            <div class="modal__body" data-modal-body></div>
        </div>
    </div>
</div>
