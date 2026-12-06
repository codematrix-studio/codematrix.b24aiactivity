<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

?>
<div class="ai-generator-module" data-ai-page="<?= htmlspecialcharsbx($currentPage ?? '') ?>">
  <div class="ai-page-loader" data-ai-page-loader aria-live="polite" aria-busy="true">
    <div class="ai-page-loader__inner">
      <span class="ai-page-loader__spinner" aria-hidden="true"></span>
      <span class="ai-page-loader__text">Загрузка…</span>
    </div>
  </div>
  <div class="ai-generator-module__inner">
    <main class="ai-generator-module__main">
      <?php require __DIR__ . '/includes/module_header_actions.php'; 