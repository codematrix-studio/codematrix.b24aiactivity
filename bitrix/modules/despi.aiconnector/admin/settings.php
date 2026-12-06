<?php



require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

IncludeModuleLangFile(__FILE__);

$APPLICATION->SetTitle(GetMessage('SETTINGS_PAGE_TITLE'));

if (!$USER->IsAdmin()) {
	$APPLICATION->AuthForm(GetMessage('ACCESS_DENIED'));
}

require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php');

if (!\Bitrix\Main\Loader::includeModule('despi.aiconnector')) {
	CAdminMessage::ShowMessage([
		'MESSAGE' => GetMessage('SETTINGS_MODULE_NOT_FOUND'),
		'TYPE' => 'ERROR',
		'HTML' => true,
	]);
	return;
}

try {
	$assetsLoader = new \Despi\Aiconnector\Core\Services\Files\AssetsLoaderService('settings');
	$assetsLoader->loadCss();
} catch (\Throwable $e) {
	CAdminMessage::ShowMessage([
		'MESSAGE' => $e->getMessage(),
		'TYPE' => 'ERROR',
		'HTML' => true,
	]);
	return;
}


$moduleVersion = (static function (): string {
	$arModuleVersion = [];
	$versionFile = __DIR__ . '/../install/version.php';
	if (is_file($versionFile)) {
		include $versionFile;
	}
	return (string)($arModuleVersion['VERSION'] ?? '');
})();


?>
<div id="app" data-module-version="<?= htmlspecialcharsbx($moduleVersion) ?>"></div>
<script>
	(function () {
		var ENTRY_ID = 'despi-aiconnector-spa-entry';
		if (document.readyState !== 'loading') { window.location.reload(); return; }
		if (document.getElementById(ENTRY_ID)) { return; }
		var s = document.createElement('script');
		s.id = ENTRY_ID;
		s.type = 'module';
		s.src = <?php echo json_encode($assetsLoader->getJsIndexFilePath()); ?>;
		(document.head || document.documentElement).appendChild(s);
	})();
</script>
<script>
	document.addEventListener('DOMContentLoaded', function () {
		const originalWorkarea = document.querySelector('.adm-workarea');
		if (!originalWorkarea) return;
		originalWorkarea.classList.remove('adm-workarea');
		const targetElements = originalWorkarea.querySelectorAll(':scope > div, :scope > h1, :scope > h2, :scope > h3');
		targetElements.forEach(function (targetElement) {
			if (
				targetElement.tagName.toLowerCase() === 'script' ||
				targetElement.tagName.toLowerCase() === 'br' ||
				targetElement.id === 'app'
			) {
				return;
			}
			if (!targetElement.parentElement.classList.contains('adm-workarea')) {
				const wrapper = document.createElement('div');
				wrapper.className = 'adm-workarea';
				targetElement.parentNode.insertBefore(wrapper, targetElement);
				wrapper.appendChild(targetElement);
			}
		});
	});
</script>
<script>
	(function () {
		var moduleId = 'despi.aiconnector';
		var globalMenuId = 'global_menu_despi_moysklad';
		var moduleModificator = moduleId.split('.').join('_');
		var activeClass = 'adm-submenu-item-active';

		function routeFromHref(href) {
			if (!href) { return ''; }
			var i = href.indexOf('#/');
			return i === -1 ? '' : href.slice(i + 2);
		}

		function currentRoute() {
			var h = window.location.hash || '';
			return h.indexOf('#/') === 0 ? h.slice(2) : '';
		}

		function syncActive(moduleNode) {
			var route = currentRoute();
			var links = moduleNode.querySelectorAll('a.adm-submenu-item-name-link');
			Array.prototype.forEach.call(links, function (link) {
				var box = link.closest('.adm-sub-submenu-block');
				var r = routeFromHref(link.getAttribute('href'));
				if (!box || !r) { return; }
				if (r === route) {
					box.classList.add(activeClass);
				} else {
					box.classList.remove(activeClass);
				}
			});
		}

		function boot(attempt) {
			var base = document.getElementById('global_submenu_' + globalMenuId);
			var icon = base
				? base.querySelector('span.adm-submenu-item-link-icon.' + moduleModificator + '_icon')
				: null;
			var moduleNode = icon ? icon.closest('.adm-sub-submenu-block') : null;
			if (!base || !moduleNode) {
				if (attempt < 40) { setTimeout(function () { boot(attempt + 1); }, 50); }
				return;
			}

			Array.prototype.forEach.call(
				base.querySelectorAll('a.adm-submenu-item-name-link[href*="docs.despi.ru"]'),
				function (a) { a.setAttribute('target', '_blank'); }
			);


			var resync = function () { syncActive(moduleNode); };
			window.addEventListener('hashchange', resync);
			resync();

			var section = document.getElementById('global_menu_' + globalMenuId);
			if (section) {
				setTimeout(function () { section.click(); }, 100);
			}
		}

		document.addEventListener('DOMContentLoaded', function () { boot(0); });
	})();
	</script>
<?php require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php'); ?>
