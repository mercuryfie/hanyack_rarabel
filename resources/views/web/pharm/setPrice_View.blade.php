@extends('web.template.layout_mypage_phar')
@section('content')

{{-- 약재상 > 환경설정 > 등급별 가격 설정. 예전 화면은 "취소·반품 내역" 목업 + 배송지 JS(setPrice_Do.js) 복사본이었다. --}}
<section class="merright">
    <livewire:pharm.grade-price />
</section>

@endsection
