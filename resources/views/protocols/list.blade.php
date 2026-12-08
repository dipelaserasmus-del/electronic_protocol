{{-- R2: page of the protocol list; the list itself is the Livewire component ProtocolList. --}}
@extends('layouts.modern')

@section('title', 'Λίστα Πρωτοκόλλων')
@section('listRefresh', '1'){{-- R2m: ↻ next to «Λίστα» in the top bar --}}

@section('content')
    <livewire:protocol-list :route-filter="$filter" :route-user="$userId" />
    {{-- R7f: an e-mail file (.eml) dropped on the list → a new protocol from it; only for users who may create protocols --}}
    @if (\App\Livewire\ListEmailDrop::allowed())
        <livewire:list-email-drop />
    @endif
    @include('partials.scroll-top')
@endsection
