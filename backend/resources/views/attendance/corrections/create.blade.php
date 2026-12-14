@extends('layouts.app')

@section('content')
    @include('attendance.partials.correction-form', ['mode' => 'create'])
@endsection
