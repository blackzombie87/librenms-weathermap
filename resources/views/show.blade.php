@extends('layouts.librenmsv1')

@section('title', $map->title())

@push('styles')
    @include('weathermap::partials.viewer-css')
@endpush

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <strong>{{ $map->title() }}</strong>
                    @unless($map->active)
                        <span class="label label-warning">inactive</span>
                    @endunless
                    <span class="pull-right">
                        @if($map->last_rendered_at)
                            <small>last updated {{ $map->last_rendered_at->diffForHumans() }}</small> &middot;
                        @endif
                        <a href="{{ route('plugin.page', ['plugin' => 'weathermap']) }}">all maps</a>
                    </span>
                </div>
                <div class="panel-body">
                    @if($rendered)
                        {{-- imagemap is rebuilt here from structured data (escaped); no engine HTML is output --}}
                        <div class="weathermapimage" id="wm-viewer" style="text-align: center;">
                            <img id="wm-image"
                                 src="{{ route('weathermap.image', ['map' => $map->id, 'v' => $generatedAt]) }}"
                                 alt="{{ $map->title() }}"
                                 width="{{ $width }}"
                                 height="{{ $height }}"
                                 usemap="#weathermap_imap">
                            <map name="weathermap_imap" id="weathermap_imap">
                                @foreach($areas as $area)
                                    <area shape="{{ $area['shape'] }}"
                                          coords="{{ $area['coords'] }}"
                                          data-coords="{{ $area['coords'] }}"
                                          @if($area['href'] !== '') href="{{ $area['href'] }}" @endif
                                          @if($area['hover'] !== null) data-wm-hover="{{ $area['hover'] }}" @endif
                                          alt="{{ $area['name'] }}">
                                @endforeach
                            </map>
                        </div>
                    @else
                        <div class="alert alert-info">
                            This map has not been rendered yet. Run
                            <code>lnms weathermap:generate</code> or wait for the next
                            scheduled run.
                            @can('admin')
                                <a href="{{ route('weathermap.manage.index') }}">Manage maps</a>
                            @endcan
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@if($rendered)
    @push('scripts')
        @include('weathermap::partials.viewer-js', ['hover' => $hover, 'traffic' => $traffic])
    @endpush
@endif
