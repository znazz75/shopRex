<?php
/**
 * Storefront "category not found" page body.
 *
 * Rendered by Controllers\Storefront\CatalogController when /category/{slug}
 * doesn't match any row in the categories table. Just the body;
 * Core\Renderer::render() wraps it in the theme's header.php/footer.php.
 *
 * @var string $pageTitle Page <title>/heading text - consumed by
 *                         header.php, not this file (see product/not_found.php
 *                         for the full explanation of why it's in scope here).
 */
?>
<h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>
<div class="alert alert-warning"><?= e(__('category.not_found_text')) ?></div>
