@extends('errors.layout')
@section('code', '403')
@section('title', 'Access denied')
@section('message', $exception->getMessage() ?: 'You do not have permission to open this page. If you believe this is a mistake, contact the administrator.')
