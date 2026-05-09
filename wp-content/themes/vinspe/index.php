<?php

declare(strict_types=1);

/**
 * The main template file.
 *
 * WordPress requires this file to exist for a valid theme.
 * Actual page rendering is handled by module controllers and
 * template partials in the /templates directory.
 */

get_header();
?>

<main id="main" role="main">
    <?php
    if (have_posts()) {
        while (have_posts()) {
            the_post();
            the_content();
        }
    }
    ?>
</main>

<?php
get_footer();
