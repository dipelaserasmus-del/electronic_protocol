{{-- FS02: the suggested folder's learning: App\Livewire\FolderSuggestions --}}
@extends('layouts.modern')

@section('title', 'Προτεινόμενος φάκελος')

@section('content')
    <livewire:folder-suggestions />
    {{-- FS04: the folders, for the rule form's folder picker (R1f) --}}
    <script type="application/json" id="suggest-folders">@json(\App\Support\Suggestions::folders(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
@endsection
