@extends('mobile.template.layout_default')
@section('content')

<link rel="stylesheet" href="./assets/web/slick/ajax-loader.gif">
<link rel="stylesheet" href="./assets/web/slick/slick-theme.css">
<link rel="stylesheet" href="./assets/web/slick/slick.css">

<!--<link rel="stylesheet" href="/path/to/react-mobile-main.css" />-->

<script src="<?= URL_COMMON_ASSETS ?>/main.js?rnd=<?= rand(); ?>"></script>
<script src="<?= URL_COMMON_ASSETS ?>/main_Do.js?rnd=<?= rand(); ?>"></script>
<script src="<?= URL_COMMON_ASSETS ?>/GaugeMeter.js"></script>

<section class="mainbanner">
    <div class="mainwrap">
        <div class="main1-1">
            <div class="maintitle">
                <p class="dd">hello?</p>

                <!--                <div id="react-root"></div>-->

                <!--                <script src="//react-mobile-main.js"></script>-->
                <div class="mtbox1-1">
                    <!--                    <p>인기 한약재</p>-->
                    <!--                    <p>금주 누적 할인률이 높은 인기 한약재 보기</p>-->
                </div>
                <!--                <div class="mtbox1-2">-->
                <!--                    <button>자세히보기 </button>-->
                <!--                </div>-->
            </div>
            <div class="merbox">
            </div>
        </div>
    </div>
</section>

@endsection
