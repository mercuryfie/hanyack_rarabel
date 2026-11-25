@extends('web.template.layout_mypage_phar')
@section('content')

<script src="<?=URL_PHARM_ASSETS?>/tradeMedicineList_Do.js?rnd=<?echo(rand()); ?>"> </script>

<script>
</script>

<section class="merright">
    <div class="common_list_wrap pmlp_wrap">
        <div class="area mb10">
            <p class="main_title ">약재 거래내역</p>
        </div>
        <div class="area filter_box flexType3 mb10">
            <div class="left flexType2">
<!--                <select name="" id="" class="select_type h32 mr10">-->
<!--                    <option value="1">30개</option>-->
<!--                    <option value="2">50개</option>-->
<!--                    <option value="3">100개</option>-->
<!--                </select>-->
                <div class="period_box flexType2 mr10">
                    <a href="#" role="button"  class="period active" >오늘</a>
                    <a href="#" role="button" class="period">1개월</a>
                    <a href="#" role="button" class="period">3개월</a>
                    <a href="#" role="button" class="period">6개월</a>
                </div>
                <div class="input_period_box flexType3 mr10">
                    <input type="date" class="input_date" id="sdate">
                    <p class="dash">-</p>
                    <input type="date" class="input_date" id="edate">
                </div>
                <select name="stype" id="stype" class="select_type h32 p5 mr10">
                    <option value="">구분 전체</option>
                    <option value="1">출고</option>
                    <option value="2">입금</option>
                </select>
                <select name="stype" id="stype" class="select_type h32 p5 mr10">
                    <option value="">과세 전체</option>
                    <option value="1">과세</option>
                    <option value="2">비과세</option>
                </select>
                <select name="vendor" id="vendor" class="select_type h32 p5 mr10">
                    <option value="">업체 전체</option>
                    <?=$body['option'];?>
                </select>
                <button type="button" id="prn_statement" name="prn_statement" class="btnType32-2 ">거래명세서 출력</button>
                {{-- 페이지를 넘겨도 체크가 유지된다. 검색 조건을 바꾸면 비워진다. --}}
                <p class="text ml10 mr5">선택 <span id="selCnt">0</span>건</p>
                <button type="button" id="btnClearSel" class="btnType32 ">선택 해제</button>


            </div>
            <div class="right flexType2">
            </div>

        </div>
        <div class="area flexType3 mb10">
            <div class="left flexType2 ">
                <p class="text ">총</p>
                <p class="text text2 ph10 ttlCnt" id="totalRs">0</p>
                <p class="text ">건</p>
<!--                <button type="button" id="btnTSearch" name="btnTSearch" class="btnType32 ">거래명세서 출력</button>-->

            </div>
            <div class="right">
                <input type="search" class="input_search mr10" id="skey" name="skey" placeholder="약재명을 검색하십시오.">
                <button type="button" id="btnTSearch" name="btnTSearch" class="btnType32-1 ">검색</button>

                <?if(!empty($body['vcode'])){?>
                    <button type="button" class="btnType32-2 " onclick="go_tradeMedicineList();">전체보기</button>
                <?}?>
            </div>

        </div>

        <div class="area area2">
            <table class="common_table">
                <thead>
                <tr>
                    <th class="ph10">
                        {{-- 전체 선택: 체크한 거래만 거래명세서에 나온다 --}}
                        <input type="checkbox" name="chkTradeAll" id="chkTradeAll" class="" title="전체 선택">
                    </th>
                    <th class="row ">날짜</th>
                    <th class="row ">구매/판매</th>
                    <th class="row h_name">약재명</th>
                    <th class="row h_name">업체명</th>
                    <th class="row ">총 무게</th>
                    <th class="row ">근당가격</th>
                    <th class="row ">수량</th>
                    <th class="row ">총 가격</th>
                    <th class="row ">거래일자</th>
                    <th class="row h_code">거래코드</th>
<!--                    <th class="row">거래명세서</th>-->
                </tr>
                </thead>
                <tbody id="dataList">
                </tbody>
            </table>
        </div>

        <div class="common_page_box flexType1 " id="pageArea" data-page="1" data-pcnt="<?=$body['pCnt'];?>" >
        </div>

    </div>

</section>
@include('web.include.pop_AddMaterial_View')
@include('web.include.pop_InMaterial_View')
@include('web.include.pop_OutMaterial_View')
@endsection
