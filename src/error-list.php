<?php
// On its own, since install.php needs it too, before there is a shop.

/**
 * The errors of a form, above it. Gets the focus when the page opens, so that
 * a screen reader starts here. An error whose key is the id of a field links
 * to that field; assets/js/accessibility.js marks the field as well.
 *
 * @param array<int|string, string>|string|null $errors The messages; where the key is the id of a field, the
 *                                                      message links to it
 * @param string $class Further CSS classes
 * @return string
 */
function errorList(array|string|null $errors, string $class = 'flash flash-error'): string
{
    $html = '';
    foreach (array_filter((array)$errors) as $field => $error) {
        $html .= '<div class="' . $class . '">' . (is_string($field) ? '<a href="#' . e($field) . '">' . e($error) . '</a>' : e($error)) . '</div>';
    }
    return $html === '' ? '' : '<div class="form-errors" role="alert" tabindex="-1" autofocus>' . $html . '</div>';
}
