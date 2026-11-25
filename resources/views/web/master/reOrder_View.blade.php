@extends('web.template.layout_mypage_dj')
@section('content')

<script src="<?=URL_DECOC_ASSETS?>/orderListDecoc.js?rnd=<?=rand();?>"></script>
<script src="<?=URL_DECOC_ASSETS?>/orderListDecoc_Do.js?rnd=<?=rand();?>"></script>

<!-- calendar ----------------------------  -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"> </script>

<section class="orderlist_dec">
    <!--    <div class="decorderli1-0">-->
    <!--    </div>-->
    <div class="decodr refund_boxtc6">
        <div class="area area1">
            <p class="head_title">다시 주문하기</p>
        </div>
        <div class="area area3 flexCol el_box1od">
            <div class="element element1 flexType2">
                <input type="checkbox" name="" id="" class="mr10" checked>
                <p class="tagType1 mr10">일반</p>
                <p class="hnname mr10">[허브팜] 황기 (황기)</p>
                <p class="option">대/수입/600g</p>
            </div>
            <div class="element element2 flexType2">
                <p class="count">102개</p>
                <p class="price">10,000원</p>
            </div>
            <div class="element element3 flexType2">
                <div class="left flexType3">
                    <i class="fa-solid fa-minus"></i>
                    <p class="count">1</p>
                    <i class="fa-solid fa-plus"></i>
                </div>
                <div class="right">
                    <p class="msg">(포장단위당 갯수)</p>
                </div>
            </div>
        </div>
        <div class="area area6 el_box2w9 flexType2">
            <p class="title">주문번호</p>
            <p class="odcode">12341234</p>
        </div>
        <div class="area el_boxatq flexType2">
            <p class="title">금액</p>
            <p class="price">10,000원</p>
        </div>
        <div class="area area4 el_box2w9 flexType4">
            <p class="title">상세설명</p>
            <textarea type="search"
                      class="desc" name="" id="" placeholder="상세설명을 입력하세요"></textarea>
        </div>

    </div>
    <div class="decodr refund_boxtc6">
        <button type="button" class="btnType100">다음</button>
    </div>

    @include('web.include.pop_DeliveryStatus_View')
    @include('web.include.pop_CancelOrderDecoc_View')
</section>

@endsection
