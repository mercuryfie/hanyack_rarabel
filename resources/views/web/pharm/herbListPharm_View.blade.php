@extends('web.template.layout_mypage_phar')
@section('content')

<!-- js ----------------------------  -->
<!--<script src="--><?php //=URL_PHARM_ASSETS?><!--/herbListPharm.js?rnd=--><?php //=rand();?><!--"></script>-->
<script src="<?=URL_PHARM_ASSETS?>/herbListPharm_Do.js?rnd=<?=rand();?>"></script>
<section class="merright">
    <div class="merright1-0">
    </div>
    <div class="common_list_wrap hlp_wrap">
        <div class="sch_box flexType3 mb10">
            <div class="cnt_box  flexType2 ">

<!--                <select name="" id="" class="select_type h32 mr10">-->
<!--                    <option value="1">30개</option>-->
<!--                    <option value="2">50개</option>-->
<!--                    <option value="3">100개</option>-->
<!--                </select>-->
<!--                <div class="flexType2">-->
<!--                    <p class="text mr10">총</p>-->
<!--                    <p class="text text2 mr10 cnt_total" id="totalRs"></p>-->
<!--                    <p class="text ">개</p>-->
<!--                </div>-->
                <input type="search" class="input_search mr10"  id="keyword" placeholder="약재명을 검색하십시오.">
                <button type="button" name="" class="btnType32-2 mr10" id="btnMedicinSearch">검색</button>
            </div>
            <div class="right flexType2">
                <button  class="btnType32 mr10" id="btnSetPrice">기본 가격 설정</button>
                <button  class="btnType32-1" id="btnMedicineReg">약재 등록</button>
            </div>
        </div>
        <div class="common_table_wrap">
            <div class="flexType2 mb10">
                <p class="text mr10">총</p>
                <p class="text text2 mr10 cnt_total" id="totalRs"></p>
                <p class="text ">개</p>
            </div>

            <table class="common_table hlp_table" >
                <tr>
                    <th class="merlirow">상품코드</th>
                    <th class="merlirow">
                        <div class="h_name">
                            약재명
                            <p class="cat fontType1">구분/가공방법</p>
                            <!--                        <div class="flexType1">-->
                            <!--                            <p class="cat fontType1">구분/가공방법</p>-->
                            <!--                            <p class="cat fontType1">가공방법</p>-->
                            <!--                        </div>-->
                        </div>
                    </th>
                    <th class="merlirow">원산지</th>
                    <th class="merlirow">단위무게(g)</th>
                    <th class="merlirow">단위갯수</th>
                    <th class="merlirow">근당가격</th>
                    <th class="merlirow">판매가격</th>
                    <th class="merlirow">총재고</th>
                    <th class="merlirow">적정재고</th>
                    <th class="merlirow">생산</th>
                    <th class="merlirow">수정</th>
                    <th class="merlirow">재고상태</th>
                    <th class="merlirow">판매상태</th>
                </tr>
                <tbody id="herbList" name="herbList">

                </tbody>
            </table>
        </div>
        <div class="common_page_box flexType1" id="pageArea" data-page="1" data-pcnt="30">


        </div>
    </div>
</section>

@include('web.include.pop_SetPrice_View')
@include('web.include.pop_ProduceHerbLog_View')
@endsection
