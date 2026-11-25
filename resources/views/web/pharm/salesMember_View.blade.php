@extends('web.template.layout_mypage_phar')
@section('content')

{{-- 약재상 > 환경설정 > 영업사원 관리 (herb_pharm_sales_member) --}}
<section class="merright">
    <livewire:pharm.sales-member />
</section>

@endsection
