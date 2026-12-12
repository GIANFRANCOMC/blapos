import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {canFavoritePage, getNavigationFallbackIcon, getNavigationIconHref} from "../../resources/js/System/Layout/Menu.js";
const read=p=>readFileSync(new URL("../../"+p,import.meta.url),"utf8");
const layout=read("resources/views/system/layouts/app.blade.php");
const nav=read("resources/views/system/layouts/partials/navigation.blade.php");
const world=read("resources/views/system/layouts/partials/navigation-world.blade.php");
const worldIcon=read("resources/views/system/components/world-icon.blade.php");
const submoduleIcon=read("resources/views/system/components/submodule-icon.blade.php");
const navbar=read("resources/views/system/layouts/partials/navbar.blade.php");
const css=read("resources/css/System/fg/navigation.css");
const behavior=read("resources/js/System/Layout/Menu.js");

test("el menú global conserva las rutas autorizadas y los mundos de una o varias páginas",()=>{
 for(const marker of ['@if($singlePage)', '$singlePage->dom_route_url', 'data-navigation-panel=', '$subSection->dom_route_url', 'NavigationMenuGroups::ordered($section->subSections->where("dom_route", "!=", "home.index"))']) assert.ok((nav+world).includes(marker),marker);
 assert.match(behavior,/panel.hidden = !visible/);
 assert.match(behavior,/if\(moduleButton.tagName === "A"\) return;/);
 assert.match(behavior,/const currentPanel = panels\.find\(panel => panel\.dataset\.navigationPanel === currentSectionId\)/);
 assert.match(world,/\$hasNavigationContext\(\$section\) \? null : \$section->subSections->first\(\)/);
 assert.match(nav,/\$worldNavigationSections->filter\(\$hasNavigationContext\)/);
 assert.match(layout,/\$hasNavigationContext = /);
 assert.match(behavior,/if\(document.documentElement.dataset.navigationPage\) return closeMobilePanel;/);
 assert.match(layout,/@include\("system\.layouts\.partials\.navigation"\)/);
 assert.doesNotMatch(layout,/fgDesign|fg-design/);
});
test("al cambiar de mundo se anima el contenido y el marco permanece estable", () => {
 assert.match(nav, /class="fg-context"[^>]*>[\s\S]*?class="fg-context__panel"/);
 assert.match(world, /aria-expanded="\{\{ \$isActiveSection && \$showNavigationContext/);
 assert.match(behavior, /renderedPanel !== panel && context\.contains\(document\.activeElement\)/);
 assert.match(behavior, /panel === renderedPanel[\s\S]*?panel\.hidden = !visible/);
 assert.match(behavior, /if\(panel\) openPanel\(panel, moduleButton, mobile\.matches \|\| event\.detail === 0\)/);
 assert.match(behavior, /if\(moveFocus \|\| moveFocusFromPanel\)\s*\{\s*\(currentPage \|\| panel\.querySelector\("\.fg-context__page"\)\)\?\.focus/);
 assert.match(behavior, /event\.key === "Escape"[^\n]*\n\s*event\.preventDefault\(\);\s*closePanel\(\);/);
 assert.match(css, /@media \(prefers-reduced-motion: no-preference\)\s*\{\s*\.fg-context__panel\.is-entering\s*\{\s*animation: fg-world-panel-in/);
 assert.doesNotMatch(css, /\.fg-(?:navigation|rail|layout-page)\s*\{[^}]*\banimation:/);
});
test("el riel y la barra superior comparten el icono y ofrecen un solo disparador visible", () => {
 const icon = read("resources/views/system/components/menu-toggle-icon.blade.php");
 assert.match(nav, /<nav id="brNavigationWorlds"[^>]*>[\s\S]*?<button\b[^>]*data-fg-menu-toggle="desktop"[^>]*aria-controls="fg-navigation-context"[\s\S]*?@include\("system\.components\.menu-toggle-icon"\)\s*<\/button>\s*<div class="fg-worlds__list">/);
 assert.match(navbar, /<button\b[^>]*data-fg-menu-toggle="mobile"[^>]*aria-controls="fg-layout-menu"[\s\S]*?@include\("system\.components\.menu-toggle-icon"\)\s*<\/button>/);
 assert.match(icon, /<svg\b[^>]*class="fg-menu-toggle__icon"[^>]*aria-hidden="true"[\s\S]*?class="fg-menu-toggle__arrow"/);
 assert.match(css, /\[data-fg-menu-toggle\]\[aria-expanded="true"\]\s+\.fg-menu-toggle__arrow\s*\{[^}]*transform:\s*scaleX\(-1\)/);
 assert.match(css, /@media \(prefers-reduced-motion: no-preference\)\s*\{[\s\S]*?\.fg-menu-toggle__arrow\s*\{[^}]*transition:[^}]*var\(--fg-control-motion\)/);
 assert.doesNotMatch(nav + css, /fg-context__close/);
 assert.match(nav, /<header class="fg-context__header">\s*<h2>[^<]+<\/h2>\s*<\/header>/);
 assert.match(nav, /<div class="fg-nav-backdrop" data-fg-menu-close aria-hidden="true"><\/div>/);
 assert.match(behavior, /backdrop\?\.addEventListener\("click", \(\) => closePanel\(\)\)/);
 assert.match(css, /\.fg-topbar[^{}]*\.fg-topbar__toggle\s*\{[^}]*display: none/);
 assert.match(css, /@media \(max-width: 767px\) \{[\s\S]*?\.fg-rail__toggle\s*\{[^}]*display: none/);
 assert.match(css, /@media \(max-width: 767px\) \{[\s\S]*?\.fg-topbar[^{}]*\.fg-topbar__toggle\s*\{[^}]*display: (?:inline-)?(?:flex|grid)/);
});
test("el menú móvil arranca cerrado también en Inicio y se abre como cajón", () => {
 assert.match(nav, /class="fg-context" id="fg-navigation-context" @if\(!\$showNavigationContext\) inert aria-hidden="true"/);
 assert.match(layout, /\$isWorkspaceHome\s*=\s*request\(\)->routeIs\(["']home\.index["']\)/);
 assert.doesNotMatch(nav + navbar, /@if\(!\$isWorkspaceHome\)/);
 assert.match(navbar, /data-fg-menu-toggle="mobile"[^>]*aria-expanded="false"\s+aria-label="Mostrar menú lateral"/);
 assert.match(behavior, /matchMedia\("\(max-width: 767px\)"\)/);
 assert.match(behavior, /let renderedPanel = initialPanel \|\| currentPanel/);
 assert.match(behavior, /setVisiblePanel\(mobile\.matches \? null : initialPanel, \{animate: false\}\)/);
 assert.match(behavior, /navigation\.inert = mobile\.matches && !drawerOpen/);
 assert.match(behavior, /content\.inert = drawerOpen/);
 assert.match(behavior, /mobileTrigger\.setAttribute\("aria-expanded", String\(drawerOpen\)\)/);
 assert.match(css, /@media \(max-width: 767px\) \{[\s\S]*?\.fg-layout-page,[^\n]*margin-left: 0/);
 assert.match(css, /@media \(max-width: 767px\) \{[\s\S]*?\.fg-navigation\s*\{[^}]*transform: translateX\(-100%\);[^}]*visibility: hidden/);
 assert.match(css, /\.fg-navigation--open \{ transform: none; visibility: visible; \}/);
 assert.match(css, /\.fg-navigation--open \+ \.fg-nav-backdrop \{[^}]*visibility: visible; pointer-events: auto/);
 assert.match(css, /\.fg-menu-motion \.fg-layout-page \{ transition: margin-left var\(--fg-load-duration\)/);
 assert.match(css, /@media \(prefers-reduced-motion: reduce\) \{\s*\.fg-menu-motion [^{}]+\{ transition: none; \}/);
});
test("al reabrir, el menú recupera el mundo de la ruta y muestra el enlace actual", () => {
 const toggle = behavior.match(/function togglePanel\(\) \{([\s\S]*?)\n    \}/)?.[1];
 assert.ok(toggle);
 assert.match(toggle, /setVisiblePanel\(currentPanel, \{drawerOpen: true\}\)/);
 assert.match(toggle, /openPanel\(currentPanel, desktopTrigger, true\)/);
 assert.match(behavior, /return revealCurrentPage\(selectedPanel\)/);
 assert.match(behavior, /if\(panel !== currentPanel\) return;[\s\S]*?\.fg-context__page\[aria-current="page"\][\s\S]*?scrollIntoView\(\{block: "nearest", inline: "nearest", behavior: "instant"\}\)/);
 assert.match(behavior, /const nextPanel = mobile\.matches \|\| context\.inert \? null : currentPanel/);
 assert.match(behavior, /const selectedSectionId = selectedPanel\?\.dataset\.navigationPanel \|\| currentSectionId/);
});
test("cerrar conserva la animación y una ruta sin submódulos recupera solo el riel", () => {
 assert.match(behavior, /if\(hasSubmenu \|\| drawerOpen\) renderedPanel = selectedPanel/);
 assert.match(behavior, /const visible = panel === renderedPanel/);
 assert.match(behavior, /desktopTrigger\.disabled = !hasSubmenu && !currentPanel/);
});
test("en móvil el panel conserva el ancho y se desliza completo al cerrar", () => {
 assert.match(css, /\.fg-navigation\.without-context:has\(\.fg-context__panel:not\(\[hidden\]\)\)\s*\{[^}]*width:/);
 const mobileMotion = css.match(/@media \(max-width: 767px\) and \(prefers-reduced-motion: no-preference\)\s*\{([\s\S]*?)\n\}/)?.[1];
 assert.ok(mobileMotion);
 assert.match(mobileMotion, /\.fg-menu-motion \.fg-navigation\s*\{[^}]*transition:\s*transform[^}]*visibility/);
 assert.doesNotMatch(mobileMotion, /transition:[^;]*\bwidth\b/);
 assert.match(mobileMotion, /\.fg-menu-motion \.fg-nav-backdrop\s*\{[^}]*transition:\s*opacity/);
});
test("la barra centra el buscador y el isotipo enlaza a Inicio cuando está autorizado", () => {
 assert.match(navbar, /fg-topbar__start[\s\S]*?@if\(\$workspaceHome\)\s*<a href="\{\{ \$workspaceHome->dom_route_url \}\}"[\s\S]*?class="fg-topbar__brand"[\s\S]*?aria-label="Inicio">[\s\S]*?data-fg-menu-toggle[\s\S]*?fg-global-search/);
 assert.match(navbar, /\$subSection->dom_route !== 'home.index'/);
 assert.doesNotMatch(navbar, /fg-topbar__home|fg-navigation-world|fa-house/);
 assert.match(layout, /@include\("system\.layouts\.partials\.navbar"\)\s*@include\("system\.layouts\.partials\.navigation"\)\s*<div class="fg-layout-page">/);
 assert.match(css, /\.fg-topbar \{[\s\S]*?position: sticky;\s*inset-block-start: 0;[\s\S]*?grid-template-columns: minmax\(var\(--fg-topbar-side-min\), 1fr\) minmax\(0, 340px\) minmax\(var\(--fg-topbar-side-min\), 1fr\)/);
 assert.match(css, /\.fg-nav-backdrop \{[^}]*inset: var\(--fg-topbar-height\) 0 0/);
 assert.match(css, /\.fg-layout \{[^}]*--fg-topbar-height: 44px/);
 assert.match(css, /@media \(max-width: 767px\) \{[\s\S]*?\.fg-layout \{ --fg-topbar-height: 48px; \}/);
});
test("el riel usa iconos legibles, rótulos breves y el indicador activo",()=>{
 assert.match(nav,/class="fg-rail"/);
 assert.doesNotMatch(nav,/fg-world--logout|fa-power-off|route\('logout'\)/);
 assert.match(css,/\.fg-world\.is-active::before/);
 assert.match(css,/\.fg-world:focus-visible \{ outline: 2px solid var\(--fg-primary-muted\)/);
 assert.match(css,/\.fg-world__icon \{[^}]*inline-size: var\(--fg-space-6\); block-size: var\(--fg-space-6\)/);
 assert.match(css, /\.fg-world__label \{[^}]*font-size: var\(--fg-micro-size\)/);
 assert.match(css,/justify-content: safe center; gap: calc\(\(var\(--fg-space-1\) \+ var\(--fg-space-2\)\) \/ 2\); flex: 1/);
 assert.match(css, /\.fg-world\[data-navigation-section\] \{[^}]*inline-size: 48px; block-size: 50px/);
 assert.doesNotMatch(css, /@media\s*\(max-height:/);
 assert.match(css, /min-height: 0; overflow-y: auto/);
});
test("los mundos comparten el componente SVG en enlaces y botones", () => {
 assert.equal([...world.matchAll(/@include\("system\.components\.world-icon"\)/g)].length, 2);
 assert.equal([...world.matchAll(/class="fg-world__label" aria-hidden="true"/g)].length, 2);
 assert.match(worldIcon, /<svg class="fg-world__icon"[^>]*viewBox="0 0 24 24"[^>]*aria-hidden="true"[^>]*focusable="false"/);
 assert.doesNotMatch(worldIcon, /sc_workspace|sc_operations|sc_configuration/);
});
test("los submódulos tienen iconos legibles y una marca asociada a la página actual", () => {
 assert.match(nav, /aria-current="[^"]*\$isActivePage[^"]*">\s*@include\("system\.components\.submodule-icon"\)\s*<span class="fg-context__page-label">\{\{ \$subSection->dom_label \}\}<\/span>/);
 assert.match(css, /\.fg-context__page \{[^}]*align-items: center;[^}]*gap: var\(--fg-space-2\);[^}]*min-height: var\(--fg-control-height-small\)[^}]*font-size: var\(--fg-help-size\)/);
 assert.match(css, /@media \(max-width: 767px\) \{[\s\S]*?\.fg-context__page \{ min-height: var\(--fg-control-height\); \}/);
 assert.match(css, /\.fg-context__page-icon \{[^}]*inline-size: var\(--fg-space-6\);[^}]*block-size: var\(--fg-space-6\)/);
 assert.match(css, /\.fg-submodule-icon \{[^}]*inline-size: var\(--fg-control-icon-size\)/);
 assert.match(css, /\.fg-context__page-icon > i \{[^}]*font-size: var\(--fg-control-icon-size\)/);
 assert.match(css, /\.fg-context__page\[aria-current="page"\]::before \{[^}]*border-inline-start: 3px solid currentColor/);
 assert.match(css, /\.fg-context__page\[aria-current="page"\] \.fg-context__page-icon \{[^}]*background: var\(--fg-primary\);[^}]*color: var\(--fg-surface\)/);
 assert.match(css, /\.fg-context__header \{[^}]*min-height: var\(--fg-topbar-height\);/);
 assert.doesNotMatch(css, /\.fg-context__page::?before/);
});
test("el menú lateral, el buscador y los favoritos usan los símbolos de los accesos autorizados", () => {
 const sprite = read("resources/views/system/components/navigation-icon-sprite.blade.php");
 assert.match(layout, /@include\("system\.components\.navigation-icon-sprite", \["spriteId" => "fg-world-icon", "entries" => \$navigationSections/);
 assert.match(layout, /@include\("system\.components\.navigation-icon-sprite", \["spriteId" => "fg-submodule-icon", "entries" => \$allowedNavigationPages/);
 assert.match(sprite, /<symbol[^\n]*viewBox="0 0 24 24"[^>]*stroke="currentColor"/);
 assert.match(sprite, /\$navigationIconPaths\[\$entry->dom_icon\]/);
 assert.match(submoduleIcon, /<span class="\{\{ \$iconClass \?\? 'fg-context__page-icon' \}\}" aria-hidden="true">/);
 assert.match(submoduleIcon, /<svg[^>]*focusable="false">\s*<use href="#[^"]+"\/>/);
 assert.match(navbar, /data-fg-search-item[^\n]*>\s*@include\("system\.components\.submodule-icon", \["iconClass" => "fg-topbar__module-icon"\]\)/);
 assert.match(navbar, /@foreach\(\$group\['items'\] as \$favoritePage\)[\s\S]*?@include\("system\.components\.submodule-icon", \["subSection" => \$favoritePage,/);
 assert.match(behavior, /getNavigationIconHref\(item\.id\)[\s\S]*?use.setAttribute\("href", href\)[\s\S]*?icon.className = getNavigationFallbackIcon\(item\.icon\)/);
});
test("las referencias SVG dependen del ID estable y del tipo de acceso", t => {
 const symbolIds = new Set(["fg-submodule-icon-40", "fg-world-icon-7"]);
 const document = {getElementById: id => symbolIds.has(id) ? {id} : null};
 const previousDocument = globalThis.document;
 globalThis.document = document;
 t.after(() => {
     if(previousDocument === undefined) delete globalThis.document;
     else globalThis.document = previousDocument;
 });
 assert.equal(getNavigationIconHref(40), "#fg-submodule-icon-40");
 assert.equal(getNavigationIconHref("40"), "#fg-submodule-icon-40");
 assert.equal(getNavigationIconHref(7, "world"), "#fg-world-icon-7");
 assert.equal(getNavigationIconHref(7), null);
 assert.equal(getNavigationIconHref(999), null);
});
test("si falta el símbolo, solo se admiten clases de icono y se muestra una alternativa por tipo", () => {
 assert.equal(getNavigationFallbackIcon("fa-solid fa-compass"), "fa-solid fa-compass");
 assert.equal(getNavigationFallbackIcon("fg-submodule-customers"), "fa-regular fa-file");
 assert.equal(getNavigationFallbackIcon('fa-solid" aria-hidden="false', "world"), "fa-solid fa-folder");
 assert.equal(getNavigationFallbackIcon(null, "world"), "fa-solid fa-folder");
});
test("los mundos conservan sus nombres accesibles sin tooltips en ningún ancho", () => {
 assert.equal([...world.matchAll(/aria-label="\{\{ \$worldLabel \}\}"/g)].length, 2);
 assert.match(world, /"sc_configuration" => "Negocio"/);
 assert.doesNotMatch(world, /"sc_people"/);
 assert.doesNotMatch(world, /(?:\btitle|data-bs-toggle|data-fg-desktop-tooltip)\b/);
 assert.doesNotMatch(behavior, /createTooltip|syncRailTooltips|data-fg-desktop-tooltip/);
});
test("Mis favoritos conserva su ruta y se oculta del catálogo de navegación",()=>{
 const catalog=read("database/seeders/SystemNavigationSeeder.php");
 const config=read("config/permissions.php");
 assert.doesNotMatch(catalog,/"id" => 23, "section_id" => 7[^\n]*"label" => "Mi cuenta"/);
 assert.match(catalog,/"id" => 10, "section_id" => 1, "menu_group_id" => null[^\n]*"dom_label" => "Mis favoritos", "dom_route" => "favorites\.index"/);
 assert.match(config,/"navigation_hidden_routes" => \["favorites\.index"\]/);
 assert.doesNotMatch(catalog,/"dom_route" => "account\.index"/);
 assert.doesNotMatch(read("vite.config.js"),/Pages\/Essentials\/account\/main\.js/);
 assert.match(layout,/\$favoritesEnabled =/);
 assert.match(nav,/NavigationMenuGroups::ordered/);
 assert.match(navbar,/@if\(\$favoritesEnabled\)/);
 assert.match(navbar,/route\('favorites\.index'\)/);
 assert.match(behavior,/if \(!root\) return;/);
});
test("Inicio y Mis favoritos se excluyen de los accesos que se pueden guardar",()=>{
 assert.equal(canFavoritePage({dom_route: "home.index"}), false);
 assert.equal(canFavoritePage({dom_route: "favorites.index"}), false);
 assert.equal(canFavoritePage({dom_route: "dashboard.index"}), true);
});
test("el CSS global se carga en head sin la apariencia ni el inicializador de Vuexy",()=>{
 assert.match(layout,/@vite\(\["resources\/css\/System\/fg\/index.css"/);
 const head=read("resources/views/system/layouts/partials/head.blade.php");
 const scripts=read("resources/views/system/layouts/partials/scripts.blade.php");
 assert.doesNotMatch(head,/core.css|theme-default.css|demo.css|br-branding.css|template-customizer/);
 assert.doesNotMatch(scripts,/assets\/js\/main.js|perfect-scrollbar|vendor\/js\/menu.js/);
 assert.match(read("resources/css/Shared/ui.css"), /bootstrap\.min\.css" layer\(fg-vendor\)/);
 assert.doesNotMatch(head,/bootstrap\.min\.css/);
 assert.match(scripts,/vendor\/js\/bootstrap.js/);
});
