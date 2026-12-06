<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

IncludeModuleLangFile(__FILE__);

function hcaig_render_view(string $htmlFile): void
{
    require __DIR__ . '/../views/layout_start.php';
    $html = (string)file_get_contents(__DIR__ . '/../views/' . $htmlFile);
    if (preg_match('/<main class="ai-generator-module__main">(.*)<\/main>/s', $html, $matches)) {
        echo $matches[1];
    } else {
        echo '<div class="ui-alert ui-alert--danger">' . htmlspecialcharsbx(GetMessage('HCAIG_VIEW_LOAD_ERROR')) . '</div>';
    }
    require __DIR__ . '/../views/layout_end.php';
}
