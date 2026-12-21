@extends('layouts.librenmsv1')

@section('title', 'Weathermap config: ' . $map->configfile)

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <strong><code>{{ $map->configfile }}</code></strong>
                    <span class="pull-right"><a href="{{ route('weathermap.manage.index') }}">back to management</a></span>
                </div>
                <div class="panel-body">
                    @if($content !== null)
                        <pre style="max-height: 70vh; overflow: auto;">{{ $content }}</pre>
                    @else
                        <div class="alert alert-danger">Config file not found: <code>{{ $path }}</code></div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
