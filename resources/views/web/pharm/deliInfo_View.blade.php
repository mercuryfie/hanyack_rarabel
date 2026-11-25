@extends('web.template.layout_mypage_dec')
@section('content')

<script src="<?=URL_DECOC_ASSETS?>/deliveryInfo_Do.js?rnd=<?=rand();?>"></script>

<section class="orderlist_dec">
@include('web.include.pop_editAddress_View')
<form action="" id="thisForm">
    <div class="deliInfoWrap">
        <div class="delInfoBox">
            <p class="head_title">배송지 관리</p>
        </div>
        <div class="delInfoBox2 "
             id="deliInfoBox" name="deliInfoBox">
        </div>
        <div type="button"
            class="newDeliInfo flexType1" name="newDeli" id="newDeli"
            onclick="">
            새 배송지 추가
        </div>
    </div>
</form>
</section>

@endsection
