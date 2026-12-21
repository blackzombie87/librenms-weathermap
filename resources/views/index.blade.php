{{-- SinglePageHook content_view: included by LibreNMS' plugins.settings wrapper with the hook's `settings` array. --}}
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <strong>Network Weathermaps</strong>
                    @can('admin')
                        <span class="pull-right"><a href="{{ route('weathermap.manage.index') }}">manage</a></span>
                    @endcan
                </div>
                <div class="panel-body">
                    @forelse($maps as $map)
                        <div style="display: inline-block; vertical-align: top; margin: 10px; text-align: center;">
                            <a href="{{ route('weathermap.show', ['map' => $map->id]) }}">
                                <img src="{{ route('weathermap.thumb', ['map' => $map->id, 'v' => $map->last_rendered_at?->getTimestamp() ?? 0]) }}"
                                     alt="{{ $map->title() }}"
                                     style="max-width: 250px; max-height: 250px; border: 1px solid #ddd;">
                                <div style="margin-top: 5px;">{{ $map->title() }}</div>
                            </a>
                            @if($map->last_rendered_at)
                                <small class="text-muted">{{ $map->last_rendered_at->diffForHumans() }}</small>
                            @endif
                        </div>
                    @empty
                        <div class="alert alert-info">
                            No maps have been rendered yet.
                            @can('admin')
                                <a href="{{ route('weathermap.manage.index') }}">Add or manage maps</a>
                            @endcan
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
