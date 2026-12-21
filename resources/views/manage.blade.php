@extends('layouts.librenmsv1')

@section('title', 'Weathermap Management')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            @if(session('wm_success'))
                <div class="alert alert-success"><pre style="white-space: pre-wrap; background: none; border: none; margin: 0; padding: 0;">{{ session('wm_success') }}</pre></div>
            @endif
            @if(session('wm_error'))
                <div class="alert alert-danger"><pre style="white-space: pre-wrap; background: none; border: none; margin: 0; padding: 0;">{{ session('wm_error') }}</pre></div>
            @endif

            <div class="panel panel-default">
                <div class="panel-heading">
                    <strong>Weathermap Management</strong>
                    <span class="pull-right"><a href="{{ route('plugin.page', ['plugin' => 'weathermap']) }}">view maps</a></span>
                </div>
                <div class="panel-body">
                    <table class="table table-condensed table-striped">
                        <tr>
                            <th style="white-space: nowrap;">Order</th>
                            <th style="white-space: nowrap;">Title</th>
                            <th style="white-space: nowrap;">Config file</th>
                            <th style="white-space: nowrap;">Active</th>
                            <th style="white-space: nowrap;">Last rendered</th>
                            <th style="white-space: nowrap;">Duration</th>
                            <th style="white-space: nowrap;">Warnings</th>
                            <th style="white-space: nowrap;">Status</th>
                            <th style="white-space: nowrap;">Actions</th>
                        </tr>
                        @forelse($maps as $map)
                            <tr>
                                <td>
                                    <form method="post" action="{{ route('weathermap.manage.reorder', $map) }}" style="display: inline;">
                                        @csrf
                                        <button name="direction" value="up" class="btn btn-xs btn-default" title="Move up">&uarr;</button>
                                        <button name="direction" value="down" class="btn btn-xs btn-default" title="Move down">&darr;</button>
                                    </form>
                                </td>
                                <td><a href="{{ route('weathermap.show', $map) }}">{{ $map->title() }}</a></td>
                                <td><a href="{{ route('weathermap.manage.config', $map) }}"><code>{{ $map->configfile }}</code></a></td>
                                <td>
                                    <form method="post" action="{{ route('weathermap.manage.toggle', $map) }}" style="display: inline;">
                                        @csrf
                                        <button class="btn btn-xs {{ $map->active ? 'btn-success' : 'btn-default' }}">
                                            {{ $map->active ? 'Yes' : 'No' }}
                                        </button>
                                    </form>
                                </td>
                                <td>{{ $map->last_rendered_at?->diffForHumans() ?? 'never' }}</td>
                                <td>{{ $map->render_duration !== null ? number_format($map->render_duration, 2) . 's' : '-' }}</td>
                                <td>{{ $map->warncount }}</td>
                                <td>
                                    @if($map->last_error)
                                        <span class="label label-danger" title="{{ $map->last_error }}">error</span>
                                        <small>{{ \Illuminate\Support\Str::limit($map->last_error, 60) }}</small>
                                    @else
                                        <span class="label label-success">ok</span>
                                    @endif
                                </td>
                                <td style="white-space: nowrap;">
                                    <span>
                                        <a class="btn btn-sm btn-default" href="{{ route('weathermap.editor', ['mapname' => $map->configfile]) }}">Edit</a>
                                        <form method="post" action="{{ route('weathermap.manage.render', $map) }}" style="display: inline; margin-left: 2px;">
                                            @csrf
                                            <button class="btn btn-sm btn-primary">Render now</button>
                                        </form>
                                    </span>
                                    <form method="post" action="{{ route('weathermap.manage.delete', $map) }}" style="display: inline-block; margin-left: 12px; padding-left: 12px; border-left: 1px solid #ddd;"
                                          onsubmit="return confirm('Remove map {{ e($map->configfile) }}? Rendered output is deleted. The config file is deleted only if the checkbox is ticked.');">
                                        @csrf
                                        <label class="checkbox-inline" style="font-weight: normal; white-space: nowrap;"
                                               title="Unticked: the .conf stays in the configs directory and is rediscovered on the next render run.">
                                            <input type="checkbox" name="delete_config" value="1"> also delete config file
                                        </label>
                                        <button class="btn btn-sm btn-danger">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9"><div class="alert alert-info" style="margin: 0;">No maps yet - upload a config or create an empty map below.</div></td></tr>
                        @endforelse
                    </table>
                </div>
            </div>

            <div class="panel panel-default">
                <div class="panel-heading"><strong>Add map</strong></div>
                <div class="panel-body">
                    <form method="post" action="{{ route('weathermap.manage.upload') }}" enctype="multipart/form-data" class="form-inline" style="margin-bottom: 15px;">
                        @csrf
                        <div class="form-group" style="min-width: 190px;">
                            <label for="wm-upload-config">Upload an existing .conf</label>
                        </div>
                        <div class="form-group">
                            <input type="file" id="wm-upload-config" name="config" accept=".conf" required>
                        </div>
                        <button class="btn btn-primary">Upload .conf</button>
                    </form>
                    <form method="post" action="{{ route('weathermap.manage.create') }}" class="form-inline">
                        @csrf
                        <div class="form-group" style="min-width: 190px;">
                            <label for="wm-create-name">Create an empty map</label>
                        </div>
                        <div class="form-group">
                            <input type="text" id="wm-create-name" class="form-control" name="name" placeholder="newmap.conf" required>
                        </div>
                        <button class="btn btn-default">Create map &amp; open editor</button>
                    </form>
                    <p style="margin-top: 10px;">
                        <small>
                            Config files land in <code>{{ $settings['configs_dir'] }}</code>; files placed
                            there directly are discovered automatically on the next render run.
                            Port targets: <code>TARGET librenms:port:{{ '{' }}port_id{{ '}' }}</code>.
                        </small>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
