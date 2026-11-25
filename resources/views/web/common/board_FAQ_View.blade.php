@extends('web.template.layout_board')
@section('content')

<!--<script src="--><?php //=URL_COMMON_ASSETS?><!--/main.js"> </script>-->
<script src="<?=URL_COMMON_ASSETS?>/board_FAQ_Do.js"> </script>


<section class="content">
    <div class="faq_wrap">
        <div class="titleBox">
            <p class="title">자주하는 질문</p>
            <p class="msg">가장 자주하시는 질문을 모두 모았습니다.</p>
        </div>
        <div class="faqBox">
            <div class="colNameBox">
                <p class="number">번호</p>
                <p class="bunryu">분류</p>
                <p class="title">제목</p>

            </div>
            <div class="contentsBox" role="button" id="faq-title" name="faq-title">
                <p class="number">1</p>
                <p href="#" class="bunryu">시스템오류</p>
                <a href="#" class="title" >최종 주문 후, [주문내역]에서 확인되지 않습니다.</a>
            </div>
            <div class="detailBox" id="detail-view" name="detail-view">
                <p class="answer-title">🧑‍💻 hello</p>
                <p class="description">hello</p>
            </div>
            <div class="contentsBox" name="faq-title">
                <p class="number">1</p>
                <p href="#" class="bunryu">시스템오류</p>
                <a href="#" class="title">최종 주문 후, [주문내역]에서 확인되지 않습니다.</a>
            </div>
            <div class="contentsBox" name="faq-title">
                <p class="number">1</p>
                <p href="#" class="bunryu">시스템오류</p>
                <a href="#" class="title">최종 주문 후, [주문내역]에서 확인되지 않습니다.</a>
            </div>
        </div>
    </div>
</section>

@endsection
