<?php
/**
 * Builds the add-on's _data XML from the files in _files.  php _files/build.php
 */
$root = dirname(__DIR__);
$dev = __DIR__;
$addon = json_decode(file_get_contents("$root/addon.json"), true);
$vid = $addon['version_id'];
$vstr = $addon['version_string'];
$ns = 'ForumForge\\DevKit';
$phrases = require "$dev/phrases.php";

function x($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8'); }
function cdata($s) { return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>'; }
function write($file, $root, $body) { file_put_contents($file, "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<$root>\n$body</$root>\n"); }

$data = "$root/_data";
@mkdir($data);

// ---------------------------------------------------------------- code
write("$data/class_extensions.xml", 'class_extensions', "  <extension from_class=\"XF\\AdminNavigation\" to_class=\"$ns\\XF\\AdminNavigation\" execute_order=\"10\" active=\"1\"/>\n");

$xml = '';
foreach ([
	['app_setup', 'appSetup', 1, 'starts measuring when the toolbar is open'],
	['app_pub_start_end', 'appPubStartEnd', 1, 'checks who the visitor is'],
	['app_pub_complete', 'appPubComplete', 9000, 'adds the toolbar to the page'],
] AS [$event, $method, $order, $description])
{
	$xml .= "  <listener event_id=\"$event\" execute_order=\"$order\" callback_class=\"$ns\\Listener\" callback_method=\"$method\" active=\"1\" hint=\"\" description=\"Developer kit: $description\"/>\n";
}
write("$data/code_event_listeners.xml", 'code_event_listeners', $xml);

write("$data/routes.xml", 'routes', "  <route route_type=\"admin\" route_prefix=\"dev-kit\" format=\"\" controller=\"$ns:DevKit\" context=\"ffdk\"/>\n"
	. "  <route route_type=\"public\" route_prefix=\"dev-kit\" format=\"\" controller=\"$ns:DevKit\" context=\"\"/>\n");
$xml = "  <admin_navigation_entry navigation_id=\"ffdk\" parent_navigation_id=\"tools\" display_order=\"2900\" icon=\"fa-code\" admin_permission_id=\"ffdkUse\" debug_only=\"0\" development_only=\"0\" hide_no_children=\"1\"/>\n";
foreach (['ffdkClasses' => 'classes', 'ffdkRelease' => 'release', 'ffdkSpeed' => 'speed', 'ffdkDemo' => 'demo'] AS $id => $link)
{
	$xml .= "  <admin_navigation_entry navigation_id=\"$id\" parent_navigation_id=\"ffdk\" display_order=\"" . (100 * (substr_count($xml, "\n"))) . "\" link=\"dev-kit/$link\" admin_permission_id=\"ffdkUse\" debug_only=\"0\" development_only=\"0\" hide_no_children=\"0\"/>\n";
}
write("$data/admin_navigation.xml", 'admin_navigation', $xml);
write("$data/admin_permission.xml", 'admin_permission', "  <admin_permission admin_permission_id=\"ffdkUse\" display_order=\"2530\"/>\n");

// ---------------------------------------------------------------- options
$yesNo = "1={{ phrase('yes') }}\n0={{ phrase('no') }}";
$options = [];
foreach (['CssClasses', 'Templates', 'PhpClasses', 'SpeedChecker', 'ClassSearch', 'ReleaseChecker', 'DemoFiller'] AS $name)
{
	$options["ffdk$name"] = ['radio', 'unsigned_integer', 1, $yesNo];
}
$options['ffdkButtonSide'] = ['radio', 'string', 'left', "left={{ phrase('ffdk_bottom_left') }}\nright={{ phrase('ffdk_bottom_right') }}"];
$xml = '';
$order = 0;
foreach ($options AS $id => [$format, $type, $default, $params])
{
	$order += 10;
	$xml .= "  <option option_id=\"$id\" edit_format=\"$format\" data_type=\"$type\" advanced=\"0\">\n    <default_value>$default</default_value>\n"
		. "    <edit_format_params>" . x($params) . "</edit_format_params>\n    <relation group_id=\"ffdk\" display_order=\"$order\"/>\n  </option>\n";
}
write("$data/options.xml", 'options', $xml);
write("$data/option_groups.xml", 'option_groups', "  <group group_id=\"ffdk\" icon=\"fa-code\" display_order=\"9130\" debug_only=\"0\"/>\n");

// ---------------------------------------------------------------- texts of the toolbar
$js = file_get_contents("$dev/js/forumforge/devkit/toolbar.js");
preg_match_all("/\bT\('([a-z_]+)'/", $js, $m);
$texts = $m[1];
foreach (array_keys($phrases) AS $name) { if (str_starts_with($name, 'ffdk_ui.kind_')) { $texts[] = substr($name, 8); } }
$texts = array_values(array_unique(array_filter($texts, fn ($t) => $t !== 'kind_')));
sort($texts);
@mkdir("$root/Data");
file_put_contents("$root/Data/texts.php", "<?php\n// made by _files/build.php: the phrases (ffdk_ui.*) that toolbar.js uses\nreturn [\n\t'" . implode("',\n\t'", $texts) . "',\n];\n");

// ---------------------------------------------------------------- templates
$templates = [];
foreach (['public', 'admin'] AS $type)
{
	foreach (glob("$dev/templates/$type/*") AS $file)
	{
		$templates["$type:" . basename($file, '.html')] = rtrim(file_get_contents($file));
	}
}
ksort($templates);
$body = '';
foreach ($templates AS $key => $template)
{
	[$type, $name] = explode(':', $key, 2);
	$body .= "  <template type=\"$type\" title=\"$name\" version_id=\"$vid\" version_string=\"$vstr\">" . cdata($template) . "</template>\n";
}
write("$data/templates.xml", 'templates', $body);

// ---------------------------------------------------------------- phrases: every one that is used must exist, and every one must be used
$code = implode("\n", $templates) . implode("\n", array_column($options, 3));
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) AS $file)
{
	if ($file->getExtension() === 'php' && !str_contains(strtr($file->getPathname(), '\\', '/'), '/_files/')) { $code .= file_get_contents($file->getPathname()); }
}
preg_match_all("/phrase(?:Deferred)?\('(ffdk_[a-z0-9_.:]+)'(?!\s*\.)/", $code, $m);
$used = array_fill_keys($m[1], true);
foreach ($texts AS $t) { $used["ffdk_ui.$t"] = true; }
preg_match_all("/->add\('\w+', [^\n]*?'([a-z_]+)'(?:, \[|, \\\$params|\))/", $code, $m);
foreach ($m[1] AS $t) { $used["ffdk_found.$t"] = true; }
foreach (['modification_not_applied', 'template_not_here', 'both_replace_method', 'both_add_method'] AS $t) { $used["ffdk_found.$t"] = true; }
$missing = array_diff_key($used, $phrases);
$unused = array_filter(array_keys($phrases), fn ($k) => str_starts_with($k, 'ffdk_') && !isset($used[$k]) && !preg_match('/^ffdk_(kind|kind_explain|check|check_explain|level)\./', $k));
if ($missing || $unused) { fwrite(STDERR, 'MISSING: ' . implode(', ', array_keys($missing)) . "\nUNUSED: " . implode(', ', $unused) . "\n"); exit(1); }

ksort($phrases);
$xml = '';
foreach ($phrases AS $title => $text)
{
	$xml .= "  <phrase title=\"" . x($title) . "\" version_id=\"$vid\" version_string=\"$vstr\">" . cdata($text) . "</phrase>\n";
}
write("$data/phrases.xml", 'phrases', $xml);

foreach (['activity_summary_definitions', 'navigation', 'cron', 'widget_definitions', 'permission_interface_groups', 'permissions', 'template_modifications', 'advertising_positions', 'api_scopes', 'bb_code_media_sites', 'bb_codes',
	'code_events', 'content_type_fields', 'help_pages', 'member_stats', 'style_properties', 'style_property_groups', 'widget_positions'] AS $f)
{
	file_put_contents("$data/$f.xml", "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<$f/>\n");
}
echo 'Built: ' . count($templates) . ' templates, ' . count($phrases) . " phrases.\n";
