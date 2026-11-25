@extends('web.template.layout_mypage_phar')
@section('content')


<!-- js ----------------------------  -->
<script src="<?=URL_PHARM_ASSETS?>/prdBarcode_Do.js?rnd=<?=rand();?>"></script>
<section class="merright">
    <div class="merright1-0">
    </div>
    <div class="tableRightBox merlibox1-1 ">
        <p>생산 바코드 출력 설정</p>
        <div class="prdBarcode_boxdzu">
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10" disabled checked>
                <p class="category mr10">바코드 출력</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">제조판매원</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">제조사 주소</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">연락처</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">포장중량</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">원산지</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">제조번호</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">허가번호</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">사용기한</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10" disabled checked>
                <p class="category mr10">약재이름</p>
            </div>
            <div class="flexType2">
                <input type="checkbox" name="" id="" class="mr10">
                <p class="category mr10">표준코드 출력</p>
            </div>
            <div class="flexType2">
                <button type="button" class="btnType3">취소</button>
                <button type="button" class="btnType4">저장</button>
            </div>
        </div>

    </div>
</section>

@endsection
