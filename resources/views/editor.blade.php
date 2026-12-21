{{--
    Standalone full-page editor, ported from Cacti plugin_weathermap v2.2.2
    weathermap-cacti-plugin-editor.php:310-1034 (driven by weathermap-core/js/editor*.js).

    Not rendered inside the LibreNMS layout. Data comes from LibrenmsWeathermap\Editor\EditorPage::data(); this view
    never calls engine functions.

    Escaping rules (B8): every value inside an inline <script> is JSON-encoded with JSON_HEX_*; everything else uses
    {{ }}. {!! !!} is used only for HTML built by upstream helpers that already escape their content (listed in
    EditorPage), and for the engine-generated inline script blocks.
--}}
@php
    $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
    $asset = fn (string $path): string => route('weathermap.editor.asset', ['path' => $path]);
    $coreFile = \LibrenmsWeathermap\Engine\EngineBoot::corePath() . '/';
    $assetV = function (string $path) use ($asset, $coreFile): string {
        $mtime = @filemtime($coreFile . $path);

        return route('weathermap.editor.asset', ['path' => $path] + ($mtime ? ['v' => $mtime] : []));
    };
    $pageGlobals = [
        'wm_editor_url' => $urls['editor'],
        'wm_manage_url' => $urls['manage'],
        'wm_info_url_target' => $urls['info_target'],
    ];
    $graphUrlTemplates = [
        'hover' => $urls['hover_template'],
        'portInfo' => $urls['port_info_template'],
        'graphInfo' => $urls['graph_info_template'],
        'deviceInfo' => $urls['device_overview_template'],
        'graphPath' => $urls['graph_path'],
        'devicePlaceholder' => $urls['device_placeholder'],
        'portPlaceholder' => $urls['port_placeholder'],
    ];
@endphp
<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='utf-8'>
    <meta name='csrf-token' content='{{ csrf_token() }}'>
    <title>PHP Weathermap Editor {{ $version }} - {{ $mapname }}</title>
    <link rel='stylesheet' type='text/css' media='screen' href='{{ $asset('jquery-ui/jquery-ui.min.css') }}'>
    <link rel='stylesheet' type='text/css' media='screen' href='{{ $assetV('css/editor.css') }}'>
    <link rel='stylesheet' type='text/css' media='screen' href='{{ $assetV('css/editor-ui-dialog-legacy.css') }}'>
    <script type='text/javascript'>
        @foreach ($pageGlobals as $name => $value)
        window.{{ $name }} = {!! json_encode($value, $jsonFlags) !!};
        @endforeach
        var infoUrlStyle = 1;
        window.wmGraphUrlTemplates = {!! json_encode($graphUrlTemplates, $jsonFlags) !!};
    </script>
    {{-- getEditorJs(): i18n strings (wmEditorText, help texts); output escaped by upstream, trusted engine output --}}
    {!! $editor_js_block !!}
    <script type='text/javascript'>
        // upstream strings still name Cacti; this plugin runs inside LibreNMS
        Object.keys(wmEditorText).forEach(function (key) {
            if (typeof wmEditorText[key] === 'string') wmEditorText[key] = wmEditorText[key].replace(/Cacti/g, 'LibreNMS');
        });
        delNodeKeepDevice = delNodeKeepDevice.replace(/Cacti/g, 'LibreNMS');
    </script>
    <script src='{{ url('js/jquery.min.js') }}' type='text/javascript'></script>
    <script src='{{ $asset('jquery-ui/jquery-ui.min.js') }}' type='text/javascript'></script>
    <script type='text/javascript'>
        // Laravel CSRF: sent with every ajax request ($.ajax, $.getJSON, FormData uploads)
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') } });

        // Host adapter for the graph/info URLs the editor builds (contract A7). Replaces the Cacti
        // graph_image.php / graph.php / graph_view.php URLs; the picker "graph id" is the LibreNMS port id.
        (function (t) {
            var P = t.portPlaceholder, D = t.devicePlaceholder;
            function pid(id) { id = String(id); return /^[1-9][0-9]*$/.test(id) ? id : null; }
            function fill(template, port, device) {
                var out = template.split(P).join(port);
                return device === undefined ? out : out.split(D).join(device);
            }
            window.wmGraphUrls = {
                // compact port_bits graph shown on hover
                hover: function (portId) {
                    portId = pid(portId);
                    return portId ? fill(t.hover, portId) : '';
                },
                // click destination for a port: the device's port page when the device id is known, else the full graph
                info: function (portId, deviceId) {
                    portId = pid(portId);
                    if (!portId) return '';
                    deviceId = pid(deviceId);
                    return deviceId ? fill(t.portInfo, portId, deviceId) : fill(t.graphInfo, portId);
                },
                deviceInfo: function (deviceId) {
                    deviceId = pid(deviceId);
                    return deviceId ? t.deviceInfo.split(D).join(deviceId) : '';
                },
                // port id referenced by a hover graph URL or a port page URL, else null
                parse: function (value) {
                    try {
                        var url = new URL(String(value), window.location.href);
                        if (url.origin !== window.location.origin) return null;
                        var graph = new URL(t.graphPath, window.location.href);
                        if (url.pathname === graph.pathname) {
                            var type = url.searchParams.get('type') || '';
                            return /^port_/.test(type) ? pid(url.searchParams.get('id')) : null;
                        }
                        var portPage = new RegExp('^' + t.portInfo.split('?')[0].replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
                            .replace(D, '[0-9]+').replace(P, '([1-9][0-9]*)') + '$');
                        var match = portPage.exec(url.pathname);
                        return match ? match[1] : null;
                    } catch (error) {
                        return null;
                    }
                }
            };
        })(window.wmGraphUrlTemplates);
    </script>
    <script src='{{ $assetV('js/editor.js') }}' type='text/javascript'></script>
    <script src='{{ $assetV('js/editor.dialogs.js') }}' type='text/javascript'></script>
    <script src='{{ $assetV('js/editor.picker.js') }}' type='text/javascript'></script>
    <script src='{{ $assetV('js/editor.compact.js') }}' type='text/javascript'></script>
    <script src='{{ $assetV('js/editor.assets.js') }}' type='text/javascript'></script>
    <script src='{{ $assetV('js/editor.history.js') }}' type='text/javascript'></script>
    <script src='{{ $assetV('js/jquery.ddslick.js') }}' type='text/javascript'></script>
    <script src='{{ $assetV('js/jquery.ui-contextmenu.js') }}' type='text/javascript'></script>
</head>
<body id='mainView' class='mainView' data-wm-theme='librenms' data-return-label='{{ $return_label }}' data-return-map='{{ $return_url }}'>
    <div id='toolbar' class='cactiTableTitleRow'>
        <ul>
            <li class='wm-history-controls'>
                <button type='button' id='wm-undo' disabled>Undo</button>
                <button type='button' id='wm-redo' disabled>Redo</button>
                <span id='wm-history-status' class='wm-visually-hidden' role='status' aria-live='polite'></span>
            </li>
            <li class='tb_active' id='tb_newfile'>{{ $return_label }}</li>
            <li class='tb_active' id='tb_addnode'>Add<br>Node</li>
            <li class='tb_active' id='tb_addlink'>Add<br>Link</li>
            <li class='tb_active' id='tb_addnote'>Add<br>Note</li>
            <li class='tb_active' id='tb_poslegend'>Position<br>Legend</li>
            <li class='tb_active' id='tb_postime'>Position<br>Timestamp</li>
            <li class='tb_active' id='tb_mapprops'>Map<br>Properties</li>
            <li class='tb_active' id='tb_mapstyle'>Map<br>Style</li>
            <li class='tb_active' id='tb_colours'>Manage<br>Colors</li>
            <li class='tb_active' id='tb_manageimages'>Manage<br>Images</li>
            <li class='tb_active' id='tb_prefs'>Editor<br>Settings</li>
            <li class='tb_coords' id='tb_coords'>Position<br>---, ---</li>
            <li class='tb_help'>
                <span id='tb_help' role='status' aria-live='polite'>Select a menu item or either right-click or click on a Node or Link to edit its properties</span>
            </li>
        </ul>
    </div>
    {{-- wm_editor_skipped_include_notice(): escaped upstream --}}
    {!! $skipped_notice !!}
    <form id='frmMain' action='{{ $urls['editor'] }}' method='post'>
        <div class='mainArea mapData'>
            <input id='xycapture' name='xycapture' width='{{ $editor_width }}' height='{{ $editor_height }}' data-width='{{ $editor_width }}' data-height='{{ $editor_height }}' style='display:none' type='image' src='{{ $image_url }}' alt='' />
            <img id='existingdata' name='existingdata' width='{{ $editor_width }}' height='{{ $editor_height }}' data-width='{{ $editor_width }}' data-height='{{ $editor_height }}' src='{{ $image_url }}' usemap='#weathermap_imap' alt='' />
            {{-- SortedImagemap(): hrefs and titles escaped upstream, scheme-checked --}}
            {!! $area_html !!}
            <input id='x' name='x' type='hidden' />
            <input id='y' name='y' type='hidden' />
            {{-- the editor JS reads these hidden fields; the upstream debug links (GET writes) are dropped --}}
            <div class='debug' style='display:none'>
                <input name='return_to' type='hidden' value='{{ $return_context }}'>
                <input id='mapname' name='mapname' type='text' value='{{ $mapname }}'>
                <input id='action' name='action' type='text' value=''>
                <input id='param' name='param' type='text' value=''>
                <input id='param2' name='param2' type='text' value=''>
                <input id='debug' name='debug' type='text' value=''>
            </div>
        </div>

        <!-- Data for overlay and selection -->
        <div class='scriptData'>
            <script type='text/javascript'>
{!! $map_js !!}
            </script>
        </div>
        <!-- End Data for overlay and selection -->



		<div id='dlgNoteProperties' class='dlgProperties' title='Note'>
			<div class='dlgBody'>
				<div id='wm-note-delete-bar' style='text-align:right;margin-bottom:8px'><button type='button' id='note_delete' class='ui-button ui-corner-all' style='color:#9b2525'>Delete Note</button></div>
				<input type='hidden' id='note_name' name='note_name' value='' />
				<table class='cactiTable'>
					<tr><td><label for='note_text'>Text</label></td><td><textarea id='note_text' name='note_text' rows='3' maxlength='2000' style='width:100%'></textarea></td></tr>
					<tr><td><label for='note_align'>Text alignment</label></td><td><select id='note_align' name='note_align'><option value='left'>Left</option><option value='centre'>Centre</option><option value='right'>Right</option></select></td></tr>
					<tr><td><label for='note_font'>Font</label></td><td><select id='note_font' name='note_font'>{!! $note_font_options_html !!}</select></td></tr>
					<tr><td>Colour</td><td><div id='note_palette' role='group' aria-label='Note colour' style='display:flex;flex-wrap:wrap;gap:6px'>
					@foreach (['#000000' => 'Black', '#0000ff' => 'Blue', '#cc0000' => 'Red', '#008000' => 'Green', '#800080' => 'Purple', '#b35900' => 'Orange', '#666666' => 'Grey', '#ffffff' => 'White'] as $colour => $label)
						<button type='button' class='wm-note-colour ui-button ui-corner-all' data-colour='{{ $colour }}' aria-pressed='false'><span aria-hidden='true' style='display:inline-block;width:12px;height:12px;background:{{ $colour }};border:1px solid #888;margin-right:5px'></span>{{ $label }}</button>
					@endforeach</div></td></tr>
					<tr><td>Position</td><td><input type='text' aria-label='X' size='4' class='ui-state-default ui-corner-all' id='note_x' name='note_x' min='0' max='{{ $editor_width }}' />,<input type='text' aria-label='Y' size='4' class='ui-state-default ui-corner-all' id='note_y' name='note_y' min='0' max='{{ $editor_height }}' /></td></tr>
				</table>
				<button type='button' id='note_advanced_toggle' class='ui-button ui-corner-all' aria-expanded='false' aria-controls='note_advanced'>Advanced settings</button><div id='note_advanced' style='display:none'><p><label for='note_colour'>Custom colour</label> <input type='color' id='note_colour' name='note_colour' value='#000000' /></p></div>
				<p id='wm-note-error' role='alert' style='display:none'></p>
			</div>
			<div class='dlgButtons'>
				<div class='dlgSubButtons'><button type='button' id='note_move' class='ui-button ui-corner-all'>Move</button><button type='button' id='note_clone' class='ui-button ui-corner-all' style='margin-right:24px'>Clone</button>
				<button type='button' class='wm_submit ui-button ui-corner-all' style='font-weight:bold'>Save</button>
				<button type='button' class='wm_cancel ui-button ui-corner-all'>Cancel</button>
				</div>
			</div>
		</div>

		<!-- Node Properties -->
		<div id='dlgNodeProperties' class='dlgProperties' title='Node Properties'>
			<div class='cactiTable'>
				<div class='dlgBody'>
					<table class='cactiTable'>
						<tr>
							<td>
								<input id='node_name' name='node_name' type='hidden' size='6'/>
							</td>
						</tr>
						<tr>
							<td>Map position (X, Y)</td>
							<td><input id='node_x' name='node_x' type='text' class='ui-state-default ui-corner-all' size='4' />,<input id='node_y' name='node_y' type='text' class='ui-state-default ui-corner-all' size='4' /></td>
						</tr>
						<tr>
							<td>Internal Name</td>
							<td><input id='node_new_name' name='node_new_name' type='text' class='ui-state-default ui-corner-all' /></td>
						</tr>
						<tr>
							<td>Label</td>
							<td><input id='node_label' name='node_label' type='text' class='ui-state-default ui-corner-all' /></td>
						</tr>
						<tr><td><label for='node_labelposition'>Display name position</label></td><td><select id='node_labelposition' name='node_labelposition'><option value='N60'>Top</option><option value='C' selected>Middle</option><option value='S60'>Bottom</option><option value='keep' hidden>Custom (raw configuration)</option></select></td></tr>
						<tr>
							<td>Icon Filename</td>
							<td>
								<select id='node_iconfilename' name='node_iconfilename'>
									{!! $icon_options_html !!}
								</select>
							</td>
						</tr>
						<tr>
							<td>Info URL(s)</td>
							<td>
								<textarea id='node_infourl' name='node_infourl' class='ui-state-default ui-corner-all' rows='2' cols='60'></textarea>
							</td>
						</tr>
						<tr>
							<td>Hover Graph URL(s)</td>
							<td>
								<textarea id='node_hover' name='node_hover' class='ui-state-default ui-corner-all' rows='2' cols='60'></textarea>
							</td>
						</tr>
						<tr>
							<td>Graph Type</td>
							<td>
								<select id='node_template' name='node_template'>
									<option value='-1' selected>All</option>
								</select>
							</td>
						</tr>
						<tr>
							<td>Device / Port Selector</td>
							<td>
								<input id='node_picker' name='node_picker' type='text' class='selectmenu-ajax ui-state-default ui-corner-all' data-action='graphs' />
							</td>
						</tr>
					</table>
				</div>
				<div class='dlgButtons'>
					<div class='dlgSubButtons'>
						<a class='ui-button ui-corner-all ui-widget' id='node_move'>Move</a>
						<a class='ui-button ui-corner-all ui-widget' id='node_delete'>Delete</a>
						<a class='ui-button ui-corner-all ui-widget' id='node_clone'>Clone</a>
						<a class='ui-button ui-corner-all ui-widget' id='node_edit'>Edit Raw Configuration</a>
						<a id='tb_node_cancel' class='wm_cancel ui-button ui-corner-all ui-widget'>Cancel</a>
						<a id='tb_node_submit' class='wm_submit ui-button ui-corner-all ui-widget'>Save</a>
					</div>
				</div>
				<div class='dlgHelp'>
					You can modify the Weathermap Node from here.  The Position columns are the X,Y position on the Map.  The Internal Name is the unique ID given to the Node.  The Label is the external name of the Node that you provide to users.  The Icon Filename is the Graphic that you want to represent the Node Object.  The INFO URL is a link that you can provide when clicking on the active Map Node.  The Hover Graph URLs are LibreNMS or other graph URLs that appear when hovering over the Node.  The Device / Port Selector is a helper for selecting LibreNMS devices and ports for the graph URLs.   There are several other Node properties possible.  However, today we are only supporting those included above.
				</div>
			</div>
		</div>
		<!-- Node Properties -->

		<!-- Link Properties -->
		<div id='dlgLinkProperties' class='dlgProperties' title='Link Properties'>
			<div class='cactiTable'>
				<div class='dlgBody'>
					<div class='dlgComment'>
						Link from '<span id='link_nodename1'>%NODE1%</span>' to '<span id='link_nodename2'>%NODE2%</span>'
					</div>
					<table class='cactiTable'>
						<tr>
							<td>
								<input id='link_name' name='link_name' type='hidden' size='6' />
							</td>
						</tr>
						<tr>
							<td>Maximum Bandwidth<br />Into<span id='link_nodename1a'>%NODE1%</span>'</td>
							<td><input id='link_bandwidth_in' name='link_bandwidth_in' type='text' class='ui-state-default ui-corner-all' size='8'/> bits/sec</td>
						</tr>
						<tr>
							<td>Maximum Bandwidth<br />Out of<span id='link_nodename1b'>%NODE1%</span>'</td>
							<td>
								<input id='link_bandwidth_out_cb' name='link_bandwidth_out_cb' type='checkbox' value='symmetric' />Same As 'In' or <input id='link_bandwidth_out' name='link_bandwidth_out' type='text' class='ui-state-default ui-corner-all' size='8' /> bits/sec
							</td>
						</tr>
						<tr>
							<td>Via Style</td>
							<td>
								<select id='viastyle' name='viastyle'>
									<option value='curved'>Curved</option>
									<option value='angled'>Angled</option>
								</select>
							</td>
						</tr>
						<tr>
							<td>Measured traffic source(s)</td>
							<td>
								<textarea id='link_target' name='link_target' class='ui-state-default ui-corner-all'></textarea>
							</td>
						</tr>
						<tr>
							<td>Data Source Selector</td>
							<td>
								<input aria-label='Traffic interface' id='link_target_picker' name='link_target_picker' type='text' class='selectmenu-ajax ui-state-default ui-corner-all' data-action='datasources' data-add-label='Add traffic source' />
							</td>
						</tr>
						<tr>
							<td>Link Width</td>
							<td><input id='link_width' name='link_width' type='text' class='ui-state-default ui-corner-all' size='3' /> pixels</td>
						</tr>
						<tr>
							<td>Click destination URL</td>
							<td>
								<textarea id='link_infourl' name='link_infourl' class='ui-state-default ui-corner-all'></textarea>
							</td>
						</tr>
						<tr><td><label for='wm-link-primary-hover'>Main hover graph URL</label></td><td><input type='hidden' id='link_hover' name='link_hover' /><textarea id='wm-link-primary-hover' class='ui-state-default ui-corner-all'></textarea><small>Shown first. Set by Use interface; additional graphs appear below it.</small></td></tr>
						<tr class='wm-link-section'><td colspan='2'><div class='cactiTableTitleRow wm-editor-section'>Additional hover graphs</div><p>Show up to two hover graphs: the main traffic graph and one additional CPU, latency or other preview. Replace changes only the additional graph.</p></td></tr>
						<tr>
							<td>Additional graph URL(s)</td>
							<td>
								<textarea id='wm-link-extra-hover' class='ui-state-default ui-corner-all' aria-label='Additional hover graph URLs'></textarea>
							</td>
						</tr>
						<tr>
							<td>Filter by graph type</td>
							<td>
								<select id='link_template' name='link_template'>
									<option value='-1' selected>All</option>
								</select>
							</td>
						</tr>
						<tr>
							<td>Choose hover graph</td>
							<td>
								<input aria-label='Choose hover graph' id='link_picker' name='link_picker' type='text' class='selectmenu-ajax ui-state-default ui-corner-all' data-action='graphs' data-add-label='Add hover graph' data-replace-label='Replace hover graphs' />
							</td>
						</tr>
						{!! $link_override_fields_html !!}
						<tr>
							<td>IN Comment</td>
							<td>
								<input id='link_commentin' name='link_commentin' type='text' class='ui-state-default ui-corner-all' size='25' />
								<select id='link_commentposin' name='link_commentposin'>
									<option value=95>95%</option>
									<option value=90>90%</option>
									<option value=80>80%</option>
									<option value=70>70%</option>
									<option value=60>60%</option>
								</select>
							</td>
						</tr>
						<tr>
							<td>OUT Comment</td>
							<td>
								<input id='link_commentout' name='link_commentout' type='text' class='ui-state-default ui-corner-all' size='25' />
								<select id='link_commentposout' name='link_commentposout'>
									<option value=5>5%</option>
									<option value=10>10%</option>
									<option value=20>20%</option>
									<option value=30>30%</option>
									<option value=40>40%</option>
									<option value=50>50%</option>
								</select>
							</td>
						</tr>
					</table>
				</div>
				<div class='dlgButtons'>
					<div class='dlgSubButtons'>
						<a class='ui-button ui-corner-all ui-widget' id='link_delete'>Delete Link</a>
						<a class='ui-button ui-corner-all ui-widget' id='link_edit'>Edit Raw Configuration</a>
						<a class='ui-button ui-corner-all ui-widget' id='link_tidy'>Tidy</a>
						<a class='ui-button ui-corner-all ui-widget' id='link_via'>Via</a>
						<a id='tb_link_cancel' class='wm_cancel ui-button ui-corner-all ui-widget'>Cancel</a>
						<a id='tb_link_submit' class='wm_submit ui-button ui-corner-all ui-widget'>Save</a>
					</div>
				</div>
				<div class='dlgHelp'>
					<p><strong>Bandwidth:</strong> Set the capacity used to calculate utilisation, for example 100M or 1G. K, M, G and T are supported. Select Same As &quot;In&quot; when both directions have equal capacity.</p>
<p><strong>Traffic interface:</strong> Search by device, port or description, or select Browse all. Choose an interface, then click Use interface to set the primary measured source, click destination and main hover graph. Additional measured sources and hover graphs are kept.</p>
<p><strong>Appearance and comments:</strong> Via Style controls curved or angled bends; Link Width controls arrow thickness. IN Comment and OUT Comment add text along each direction. The percentage sets the text position along the link. Comment Style places comments beside the link (Edge) or over the arrow (Centre); Use map default follows Map Style.</p>
<p><strong>Additional hover graphs:</strong> Show a maximum of two hover graphs: the main traffic graph and one extra, such as CPU, latency or another interface. Filter by graph type narrows the choices. Add hover graph adds the extra; Replace hover graphs changes it; Remove graph removes it. The main traffic graph, measured traffic and link click destination stay unchanged. In the viewer, each preview opens its own full graph when clicked.</p>
<p><strong>Advanced settings:</strong> Optional controls for moving the IN/OUT traffic labels, combining measured sources, changing the click destination and entering custom hover image URLs. Traffic label positions move the utilisation boxes along the link, independently of comment positions. Use map default follows Map Style. A normal traffic link usually needs no changes here.</p>
<p><strong>Combining traffic sources:</strong> Add traffic source adds another interface to the map total, separately for IN and OUT. Remove source removes an additional source. Change the primary source using Use interface at the top. The combined traffic is compared with the configured bandwidth to calculate utilisation. No combined graph is created automatically; create a matching aggregate graph in LibreNMS and enter its click and hover URLs if needed. Separate map links are usually clearer for primary and backup connections.</p>
<p><strong>Manual sources and URLs:</strong> The source text box edits the complete measured-source list, including the primary source. Click destination URL controls where clicking the map link goes. Main hover graph URL sets the first preview; Additional graph URL(s) accepts one extra image URL. This extra is also managed under Additional hover graphs.</p>
<p><strong>Tidy and Via:</strong> Tidy adjusts the link layout. Via lets you place a bend point on the map.</p>
<p><strong>Edit Raw Configuration:</strong> Edit the underlying map syntax for settings beyond this form.</p>
				</div>
			</div>
		</div>
		<!-- Link Properties -->

		<!-- Map Properties -->
		<div id='dlgMapProperties' class='dlgProperties' title='Map Properties'>
			<div class='cactiTable'>
				<div class='dlgBody'>
					<table class='cactiTable'>
						<tr><td colspan='2'><div class='cactiTableTitleRow wm-editor-section'>Map Details</div></td></tr>
						<tr>
							<td>Map Title</td>
							<td><input id='map_title' name='map_title' type='text' class='ui-state-default ui-corner-all' size='40' value='{{ $map['title'] }}'/></td>
						</tr>
						<tr>
							<td>Legend Text</td>
							<td><input id='map_legend' name='map_legend' type='text' class='ui-state-default ui-corner-all' size='25' value='{{ $map['legend'] }}' /></td>
						</tr>
						<tr>
							<td>Timestamp Text</td>
							<td><input id='map_stamp' name='map_stamp' type='text' class='ui-state-default ui-corner-all' size='40' value='{{ $map['stamp'] }}' /></td>
						</tr>
						<tr><td colspan='2'><div class='cactiTableTitleRow wm-editor-section'>Background and Canvas</div></td></tr>
						<tr>
							<td>Background Image</td>
							<td>
								<select id='map_bgfile' name='map_bgfile'>
									{!! $background_options_html !!}
								</select>
							</td>
						</tr>
						<tr>
							<td>Map Background Colour</td>
							<td><input type='hidden' id='map_background_colour' name='map_background_colour' value='{{ $map['background_colour'] }}' />
								<div id='wm-map-background-colour'></div>
								<small>Shown without an image, or through its transparent areas.</small>
							</td>
						</tr>
						<tr>
							<td><label for='map_background_sizing'>Background sizing</label></td>
							<td><select id='map_background_sizing' name='map_background_sizing'>
							{!! $sizing_options_html !!}
							</select></td>
						</tr>

						<tr>
							<td>Map Size</td>
							<td>
								<input id='map_width' name='map_width' type='text' class='ui-state-default ui-corner-all' size='5' value='{{ $map['width'] }}' /> x
								<input id='map_height' name='map_height' type='text' class='ui-state-default ui-corner-all' size='5' value='{{ $map['height'] }}' /> pixels
							</td>
						</tr>
						<tr><td colspan='2'><div class='cactiTableTitleRow wm-editor-section'>Default Link Capacity</div></td></tr>

						<tr>
							<td>Default Link Bandwidth</td>
							<td>
								<input id='map_linkdefaultbwin' name='map_linkdefaultbwin' type='text' class='ui-state-default ui-corner-all' size='6' value='{{ $map['bw_in'] }}' /> bit/sec in, <input id='map_linkdefaultbwout' name='map_linkdefaultbwout' type='text' class='ui-state-default ui-corner-all' size='6' value='{{ $map['bw_out'] }}' /> bit/sec out
							</td>
						</tr>

					</table>
				</div>
				<div class='dlgButtons'>
					<div class='dlgSubButtons'>
						<a id='tb_map_cancel' class='wm_cancel ui-button ui-corner-all ui-widget'>Cancel</a>
						<a id='tb_map_submit' class='wm_submit ui-button ui-corner-all ui-widget'>Save</a>
					</div>
				</div>
				<div class='dlgHelp'>
					Set the map’s title, legend, timestamp, background and canvas size, plus the default bandwidth for links. Map dimensions are measured in pixels; link appearance defaults are in Map Style.
				</div>
			</div>
		</div>
		<!-- Map Properties -->

		<!-- Map Style -->
		<div id='dlgMapStyle' class='dlgProperties' title='Map Style'>
			<div class='cactiTable'>
				<div class='dlgBody'>
					<table class='cactiTable'>
						<tr><td colspan='2'>
						<div class='cactiTableTitleRow wm-editor-section'>Map Defaults</div>
						</td></tr>
						<tr>
							<td>HTML Style</td>
							<td>
								<select id='mapstyle_htmlstyle' name='mapstyle_htmlstyle'>
									<option @selected($map['htmlstyle'] == 'overlib') value='overlib'>Dynamic HTML</option>
									<option @selected($map['htmlstyle'] == 'static') value='static'>Static HTML</option>
								</select>
							</td>
						</tr>
						<tr>
							<td>Key Style</td>
							<td>
								<select id='mapstyle_keystyle' name='mapstyle_keystyle' class='ui-state-default ui-corner-all'>
									{!! $keystyle_options_html !!}
								</select>
							</td>
						</tr>
						<tr>
							<td>Legend Font</td>
							<td>{!! $legend_font_html !!}</td>
						</tr>
						<tr><td colspan='2'>
						<div class='cactiTableTitleRow wm-editor-section'>Node Defaults</div>
						</td></tr>
						<tr>
							<td>Node Font</td>
							<td>{!! $node_font_html !!}</td>
						</tr>


						<tr><td colspan='2'>
						<div class='cactiTableTitleRow wm-editor-section'>Link Appearance Defaults</div>
						</td></tr>
						<tr>
							<td><label for='mapstyle_defaultwidth'>Default Link Width</label></td>
							<td><input id='mapstyle_defaultwidth' name='mapstyle_defaultwidth' type='text' class='ui-state-default ui-corner-all' size='6' value='{{ $map['link_width'] }}' /> pixels</td>
						</tr>
						<tr>
							<td>Link Labels</td>
							<td>
								<select id='mapstyle_linklabels' name='mapstyle_linklabels'>
									<option @selected($map['labelstyle'] == 'bits') value='bits'>Bits/sec</option>
									<option @selected($map['labelstyle'] == 'percent') value='percent'>Percentage</option>
									<option @selected($map['labelstyle'] == 'none') value='none'>None</option>
								</select>
							</td>
						</tr>
						<tr>
							<td>Arrow Style</td>
							<td>
								<select id='mapstyle_arrowstyle' name='mapstyle_arrowstyle'>
									<option @selected($map['arrowstyle'] == 'classic') value='classic'>Classic</option>
									<option @selected($map['arrowstyle'] == 'compact') value='compact'>Compact</option>
								</select>
							</td>
						</tr>
						<tr>
							<td><label for='mapstyle_linkfont'>Traffic Label Font</label></td>
							<td>{!! $link_font_html !!}</td>
						</tr>

						{!! $link_position_fields_html !!}
						{!! $comment_style_fields_html !!}



					</table>
<details class='wm-mapstyle-advanced' style='margin-top: 12px;'>
<summary style='cursor: pointer; padding: 8px 0;'>Advanced settings</summary>
<p>Hover dimensions use pixels. Set 0 for automatic sizing. Width limits the preview size; height is a legacy hint and may not change the displayed height. Graph URLs can specify their own image dimensions.</p>
<table style='width: 100%;'>
						<tr>
							<td><label for='mapstyle_nodewidth'>Node Hover Width (pixels)</label></td>
							<td>
								<input id='mapstyle_nodewidth' name='mapstyle_nodewidth' type='text' size='6' class='ui-state-default ui-corner-all' value='{{ $map['node_hover_width'] }}'>
							</td>
						</tr>
						<tr>
							<td><label for='mapstyle_nodeheight'>Node Hover Height (pixels)</label></td>
							<td>
								<input id='mapstyle_nodeheight' name='mapstyle_nodeheight' type='text' size='6' class='ui-state-default ui-corner-all' value='{{ $map['node_hover_height'] }}'>
							</td>
						</tr>
						<tr>
							<td><label for='mapstyle_linkwidth'>Link Hover Width (pixels)</label></td>
							<td>
								<input id='mapstyle_linkwidth' name='mapstyle_linkwidth' type='text' size='6' class='ui-state-default ui-corner-all' value='{{ $map['link_hover_width'] }}'>
							</td>
						</tr>
						<tr>
							<td><label for='mapstyle_linkheight'>Link Hover Height (pixels)</label></td>
							<td>
								<input id='mapstyle_linkheight' name='mapstyle_linkheight' type='text' size='6' class='ui-state-default ui-corner-all' value='{{ $map['link_hover_height'] }}'>
							</td>
						</tr>
</table>
</details>

				</div>
				<div class='dlgButtons'>
					<div class='dlgSubButtons'>
						<a id='tb_mapstyle_cancel' class='wm_cancel ui-button ui-corner-all ui-widget'>Cancel</a>
						<a id='tb_mapstyle_submit' class='wm_submit ui-button ui-corner-all ui-widget'>Save</a>
					</div>
				</div>
				<div class='dlgHelp'>
					The Map Style form allows you to alter some, but not all Map style settings.  See the Documentation for additional style options.
				</div>
			</div>
		</div>

		<!-- Map Style -->

		<!-- Colours -->
		<div id='dlgColours' class='dlgProperties' title='Manage Colors'>
			<div class='dlgBody'>
				<p id='wm-colours-error' role='alert'></p>
				<div class='cactiTableTitleRow wm-editor-section'>Link Appearance</div>
				<table class='cactiTable'><tr><th scope='row'>Link Border Colour</th><td id='wm-outline-colour'></td></tr><tr><th scope='row'><label for='wm-comment-colour-select'>Link Comment Colour</label></th><td id='wm-comment-colour'></td></tr></table>
				<label><input type='checkbox' id='wm-traffic-pulse'> Pulse links at 80%+</label>
				<p>Links at 80% utilisation or above pulse in their traffic colour.</p>
				<div class='cactiTableTitleRow wm-editor-section'>Traffic Load Colours</div>
				<label for='wm-traffic-preset'>Colour preset</label>
				<select id='wm-traffic-preset'><option value='classic'>Default (Classic)</option><option value='signals'>Green / Amber / Red</option><option value='ocean'>Ocean Blues</option><option value='heat'>Purple / Orange / Red</option><option value='modern'>Modern Greens</option><option value='sunrise'>Sunrise Amber</option><option value='midwinter'>Midwinter Ice</option><option value='custom'>Custom</option></select>
				<p>Colours show how much of a link's bandwidth is being used. For example, 75% means three quarters of its capacity.</p>
				<div id='wm-traffic-preview' aria-live='polite'></div>
				<p>Presets replace the DEFAULT traffic scale when you Save. Other named scales are kept.</p>
				<details id='wm-traffic-advanced'><summary>Advanced settings</summary>
				<p>Each row is a colour range. From and To are its limits, Colour is the fill, and Gradient End blends towards another colour. Label adds optional legend text. Scale names group ranges; DEFAULT is the usual traffic scale. Custom scales can use other units.</p>
				<table class='cactiTable'><thead><tr><th>Scale</th><th>From (usually %)</th><th>To (usually %)</th><th>Colour</th><th>Gradient End</th><th>Label</th><th></th></tr></thead><tbody id='wm-scale-rows'></tbody></table>
				<button type='button' id='wm-scale-add' class='ui-button ui-corner-all ui-widget'>Add range</button>
				</details>
			</div>
			<div class='dlgButtons'><div class='dlgSubButtons'>
				<a class='wm_cancel ui-button ui-corner-all ui-widget'>Cancel</a>
				<button type='button' id='wm-colours-save' class='ui-button ui-corner-all ui-widget'>Save</button>
			</div></div>
			<div class='dlgHelp'>Scale ranges use the units configured for each link or node; traffic links normally use percentages.</div>
		</div>
		<!-- Colours -->

		<!-- Images -->
		<div id='dlgImages' class='dlgProperties' title='Manage Images'>
			<div class='dlgBody'>
				<p id='wm-images-error' role='alert'></p>
				<div class='cactiTableTitleRow wm-editor-section'>Node Icons</div>
				<div class='wm-image-uploader'><label for='wm-image-file-objects'>Upload node icon</label><input type='file' id='wm-image-file-objects' accept='image/png,image/jpeg,image/gif'><button type='button' class='wm-image-upload ui-button ui-corner-all ui-widget' data-kind='objects'>Upload Node Icon</button></div>
				<p id='wm-images-objects-count'></p><div id='wm-images-objects' class='wm-image-library' aria-label='Existing node icons'></div>
				<div class='cactiTableTitleRow wm-editor-section'>Background Images</div>
				<div class='wm-image-uploader'><label for='wm-image-file-backgrounds'>Upload background</label><input type='file' id='wm-image-file-backgrounds' accept='image/png,image/jpeg,image/gif'><button type='button' class='wm-image-upload ui-button ui-corner-all ui-widget' data-kind='backgrounds'>Upload Background</button></div>
				<p id='wm-images-backgrounds-count'></p><div id='wm-images-backgrounds' class='wm-image-library' aria-label='Existing background images'></div>
			</div>
			<div class='dlgButtons'><div class='dlgSubButtons'><button type='button' class='wm_cancel ui-button ui-corner-all ui-widget'>Close</button></div></div>
			<div class='dlgHelp'>PNG, JPG/JPEG or GIF files up to 5 MB and 4 million pixels. GIF uploads use the first frame. Uploads are saved immediately. Images referenced by a map configuration cannot be deleted.</div>
		</div>
		<!-- Images -->

		<!-- TextEdit -->
        <div id='dlgTextEdit' class='dlgProperties' title='Edit Raw Configuration'>
			<div class='cactiTable'>
				<div class='dlgBody'>
					<p>Edit the raw configuration for this map object.</p>
	   	             <textarea id='item_configtext' name='item_configtext' cols='80' rows='15'></textarea>
				</div>
				<div class='dlgHelp'>
					Advanced: changes are saved directly to the map configuration without syntax validation. Use Properties for the normal editing controls.
				</div>
				<div class='dlgButtons'>
					<div class='dlgSubButtons'>
						<a id='tb_textedit_cancel' class='wm_cancel ui-button ui-corner-all ui-widget'>Cancel</a>
						<a id='tb_textedit_submit' class='wm_submit ui-button ui-corner-all ui-widget'>Save</a>
					</div>
				</div>
			</div>
		</div>
		<!-- TextEdit -->

		<!-- TextEditSettings -->
		<div id='dlgEditorSettings' class='dlgProperties' title='Editor Settings'>
			<div class='cactiTable'>
				<div class='dlgBody'>
					<table class='cactiTable'>
						<tr><td colspan='2'><div class='cactiTableTitleRow wm-editor-section'>Overlays</div></td></tr>
						<tr>
							<td>Show VIAs overlay</td>
							<td>
								<select id='editorsettings_showvias' name='editorsettings_showvias'>
									<option @selected($settings['use_overlay']) value='1'>Yes</option>
									<option @selected(! ($settings['use_overlay'])) value='0'>No</option>
								</select>
							</td>
						</tr>
						<tr>
							<td>Show Relative Positions overlay</td>
							<td>
								<select id='editorsettings_showrelative' name='editorsettings_showrelative'>
									<option @selected($settings['use_relative_overlay']) value='1'>Yes</option>
									<option @selected(! ($settings['use_relative_overlay'])) value='0'>No</option>
								</select>
							</td>
						</tr>
						<tr><td colspan='2'><div class='cactiTableTitleRow wm-editor-section'>Placement</div></td></tr>
						<tr>
							<td>Snap To Grid</td>
							<td>
								<select id='editorsettings_gridsnap' name='editorsettings_gridsnap'>
									<option @selected($settings['grid_snap'] === 0) value='NO'>No</option>
									<option @selected($settings['grid_snap'] == 5) value='5'>5 pixels</option>
									<option @selected($settings['grid_snap'] == 10) value='10'>10 pixels</option>
									<option @selected($settings['grid_snap'] == 15) value='15'>15 pixels</option>
									<option @selected($settings['grid_snap'] == 20) value='20'>20 pixels</option>
									<option @selected($settings['grid_snap'] == 50) value='50'>50 pixels</option>
									<option @selected($settings['grid_snap'] == 100) value='100'>100 pixels</option>
								</select>
							</td>
						</tr>
					</table>
				</div>
				<div class='dlgButtons'>
					<div class='dlgSubButtons'>
						<a id='tb_editorsettings_cancel' class='wm_cancel ui-button ui-corner-all ui-widget'>Cancel</a>
						<a id='tb_editorsettings_submit' class='wm_submit ui-button ui-corner-all ui-widget'>Save</a>
					</div>
				</div>
				<div class='dlgHelp'>
					This form allows you to control a select number of Editor Settings including both Overlay Style and Snap Settings in pixels.
				</div>
			</div>
		</div>
		<!-- TextEditSettings -->
	</form>
	
</body>
</html>
