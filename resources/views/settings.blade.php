<div style="margin: 15px;">
    <h4>Weathermap Settings</h4>

    @if(session('wm_success'))
        <div class="alert alert-success">{{ session('wm_success') }}</div>
    @endif
    @if(isset($errors) && $errors->any())
        <div class="alert alert-danger">
            <ul style="margin: 0;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="post" action="{{ \Illuminate\Support\Facades\Route::has('weathermap.manage.settings') ? route('weathermap.manage.settings') : route('plugin.update', ['plugin' => 'weathermap']) }}">
        @csrf
        @foreach($extra as $key => $value)
            @if(is_scalar($value))
                <input type="hidden" name="settings[{{ $key }}]" value="{{ $value }}">
            @endif
        @endforeach
        <table class="table table-condensed" style="max-width: 700px;">
            <tr>
                <th>Setting</th>
                <th>Value</th>
            </tr>
            <tr>
                <td><label for="default_in_ds">Default inbound data source</label></td>
                <td><input class="form-control" id="default_in_ds" type="text" name="settings[default_in_ds]" required
                           pattern="[A-Za-z0-9_\-]+" maxlength="64"
                           value="{{ old('settings.default_in_ds', $values['default_in_ds'] ?? $effective['default_in_ds']) }}"></td>
            </tr>
            <tr>
                <td><label for="default_out_ds">Default outbound data source</label></td>
                <td><input class="form-control" id="default_out_ds" type="text" name="settings[default_out_ds]" required
                           pattern="[A-Za-z0-9_\-]+" maxlength="64"
                           value="{{ old('settings.default_out_ds', $values['default_out_ds'] ?? $effective['default_out_ds']) }}"></td>
            </tr>
            <tr>
                <td><label for="thumb_size">Thumbnail size (px, 50-1000)</label></td>
                <td><input class="form-control" id="thumb_size" type="number" min="50" max="1000" name="settings[thumb_size]" required
                           value="{{ old('settings.thumb_size', $values['thumb_size'] ?? $effective['thumb_size']) }}"></td>
            </tr>
        </table>
        <button type="submit" class="btn btn-primary">Save</button>
    </form>

    <h5 style="margin-top: 20px;">Effective environment (read-only)</h5>
    <table class="table table-condensed" style="max-width: 700px;">
        <tr><td>rrdtool</td><td><code>{{ $effective['rrdtool'] ?? 'not found' }}</code></td></tr>
        <tr><td>fping</td><td><code>{{ $effective['fping'] ?? 'not found' }}</code></td></tr>
        <tr><td>rrdcached</td><td><code>{{ $effective['rrdcached'] !== '' ? $effective['rrdcached'] : '(not used)' }}</code></td></tr>
        <tr><td>RRD directory</td><td><code>{{ $effective['rrd_dir'] }}</code></td></tr>
        <tr><td>RRD backend</td><td><code>{{ $effective['rrdcached'] !== '' ? 'rrdcached' : 'local files' }}</code></td></tr>
        <tr><td>Storage</td><td><code>{{ $effective['storage_dir'] }}</code></td></tr>
        <tr><td>Configs</td><td><code>{{ $effective['configs_dir'] }}</code></td></tr>
        <tr><td>Output</td><td><code>{{ $effective['output_dir'] }}</code></td></tr>
        <tr><td>History</td><td><code>{{ $effective['history_dir'] }}</code></td></tr>
    </table>
    <p>
        These values come from LibreNMS or are fixed; they cannot be changed here.
        Maps are rendered every 5 minutes by the LibreNMS scheduler (<code>weathermap:generate</code>).
        Config files (<code>*.conf</code>) in the configs directory are discovered automatically.
    </p>
</div>
