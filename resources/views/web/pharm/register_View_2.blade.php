@extends('web.template.layout_mypage_phar')
@section('content')


<!-- calendar ----------------------------  -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"> </script>
<!-- ckeditor ----------------------------  -->
<script src="https://cdn.ckeditor.com/ckeditor5/27.1.0/classic/ckeditor.js"> </script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-validate/1.19.5/jquery.validate.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-validate/1.19.5/additional-methods.min.js"></script>
 <!-- js ----------------------------  -->
<script src="<?=URL_PHARM_ASSETS?>/register_Do.js?rnd=<?= rand(); ?>"></script>
<script src="<?=URL_PHARM_ASSETS?>/register.js?rnd=<?= rand(); ?>"></script>
<script>
</script>
<form id="regForm" method="post" onsubmit="return false">
    <?if(fn_ArrayCnt($body['info'])>0){?>
        <input type="hidden" name="rCode" id="rCode" value="<?=$body['info']['code'];?>" />
        <input type="hidden" name="mdcode" id="mdcode" value="<?=$body['info']['mdcode'];?>" />
        <input type="hidden" name="medicode" id="medicode" value="<?=$body['info']['medicode'];?>" />
        <input type="hidden" name="mdname" id="mdname" value="<?=$body['info']['mdname'];?>" />
    <?}else{?>
        <input type="hidden" name="rCode" id="rCode" />
        <input type="hidden" name="mdcode" id="mdcode" />
        <input type="hidden" name="medicode" id="medicode" />
        <input type="hidden" name="mdname" id="mdname" />
    <?}?>
    <input type="hidden" name="p_uid" id="p_uid" value="<?=$body['uid'];?>" />
    <input type="hidden" name="micode" id="micode" value="<?=$body['micode'];?>" />
    <input type="hidden" name="method" id="method" />


    <div class="merright">
        <section class="merright">
            <div class="merright1-0">
            </div>
            <div class="rightBox merright1-1 hbsearch">
                <div class="herbTtl">
                    <p class="must"></p>
                    <p>본초검색</p>
                </div>

                <div class="herbbtn1-4">
                    <p class="HDName">-</p>
                    <p>약재명으로 검색하세요.</p>
                </div>
                <div class="col2 idx1-2 btnon">
                    <button onclick="Search_HDMedicine(this,1,'ㄱ');" type="button" class="btn_cho">ㄱ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㄴ');" type="button" class="btn_cho">ㄴ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㄷ');" type="button" class="btn_cho">ㄷ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㄹ');" type="button" class="btn_cho">ㄹ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㅁ');" type="button" class="btn_cho">ㅁ</button>

                    <button onclick="Search_HDMedicine(this,1,'ㅂ');" type="button" class="btn_cho">ㅂ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㅅ');" type="button" class="btn_cho">ㅅ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㅇ');" type="button" class="btn_cho">ㅇ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㅈ');" type="button" class="btn_cho">ㅈ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㅊ');" type="button" class="btn_cho">ㅊ</button>

                    <button onclick="Search_HDMedicine(this,1,'ㅋ');" type="button" class="btn_cho">ㅋ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㅌ');" type="button" class="btn_cho">ㅌ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㅍ');" type="button" class="btn_cho">ㅍ</button>
                    <button onclick="Search_HDMedicine(this,1,'ㅎ');" type="button" class="btn_cho">ㅎ</button>
                </div>
                <div class="herbbox">
                    <div class="herbbtn1-1">
                        <input type="search" class="searchInput"
                            id="txtHD" name="txtHD" placeholder="검색어 입력 후, 엔터를 누르세요." onfocus="ini_Form1();">
                        <button class="herbtoggle" type="button"><i class="fas fa-caret-down downbtn"></i></button>

                    </div>
                    <div class="herbbtn1-2" id="HD_List">
                    </div>
                </div>
            </div>
            <div class="rightBox merright1-2">
                <p>약재 복사</p>
                <div class="tempbox">
                    <div class="tempbtn1-1">
                        <button class="selectedtemp" type="button" id="hdlist_cmt" name="hdlist_cmt" onclick="show_HDList2();">본초를 검색하세요.</button>
                        <button class="temptoggle" type="button" id="hdlist2_tog" name="hdlist2_tog" onclick="show_HDList2();"> <i class="fas fa-caret-down"></i></button>
                    </div>
                    <div class="tempbtn1-2" id="HD_List2">
                    </div>
                </div>
            </div>
            <div class="rightBox merright1-3">
                <p>상품 정보</p>
                <div class="infobox">
                    <div class="merinfo infotype0">
                        <p class="must"></p>
                        <p>본초명</p>
                        <p class="HDName">-</p>
                    </div>
                    <div class="merinfo infotype1">
                        <p class="must"></p>
                        <p>약재명</p>
                        <input type="search" id="o_name" name="o_name" placeholder="ex. 감초" class="inputType240">
                    </div>
<!--                    <div class="merinfo infotype1">-->
<!--                        <p class="must"></p>-->
<!--                        <p>제조번호</p>-->
<!--                        <input type="search" id="o_number" name="o_number" placeholder="" class="inputType240">-->
<!--                    </div>-->
                    <div class="merinfo infotype2">
                        <p class="must notmust"></p>
                        <p>구분</p>
                        <select name="gubun1" id="gubun1">
                            <option value="">본초를 검색하세요.</option>
                        </select>
                    </div>
                    <div class="merinfo infotype3">
                        <p class="must notmust"></p>
                        <p>가공방법</p>
                        <select name="o_option2" id="o_option2">
                            <?= $body['option2']; ?>
                        </select>
                    </div>
                    <div class="merinfo infotype4">
                        <p class="must"></p>
                        <p>포장단위</p>
                        <select name="o_weight" id="o_weight"  >
                            <?= $body['option3']; ?>
                        </select>
                    </div>
                    <div class="merinfo infotype4">
                        <p class="must"></p>
                        <p>박스당수량</p>
                        <input type="number" id="boxCnt" name="boxCnt" placeholder="숫자만입력" class="inputType240">개
                    </div>
                    <div class="merinfo infotype5">
                        <p class="must"></p>
                        <p>원산지</p>
                        <select name="o_nation" id="o_nation">
                            <?= $body['nation']; ?>
                        </select>
                    </div>
                </div>

<!--                <div class="date_wrap">-->
<!--                    <div class="option_type">-->
<!--                        <p class="must"></p>-->
<!--                        <p class="title">제조일자</p>-->
<!--                        <input type="text" id="makedate" name="makedate" class="datepicker datepicker1-1 d_start inputType160" placeholder="날짜 선택" readonly>-->
<!--                        <i class="fa-regular fa-calendar calicon" id="calicon1-4" name=""></i>-->
<!--                    </div>-->
<!--                    <div class="option_type">-->
<!--                        <p class="must"></p>-->
<!--                        <p class="title">유통기한</p>-->
<!--                        <div class="option_date pribox1-3 btnon" name="pe_boxx7z">  -->
<!--                            <button onclick="on_method('1');" id="pemethod1" name="pemethod" type="button"-->
<!--                                    class="btnType1 ">3년-->
<!--                            </button>-->
<!--                            <button onclick="on_method('2');" id="pemethod2" name="pemethod" type="button"-->
<!--                                    class="btnType1 ">2년-->
<!--                            </button>-->
<!--                            <button onclick="on_method('3');" id="pemethod3" name="pemethod" type="button"-->
<!--                                    class="btnType1 ">1년-->
<!--                            </button>-->
<!--                            <button onclick="on_method('4');" id="pemethod4" name="pemethod" type="button"-->
<!--                                    class="btnType1 ">6개월-->
<!--                            </button>-->
<!--                        </div>-->
<!--                    </div>-->
<!--                    <div class="option_type  ">-->
<!--                        <p class="notmust"></p>-->
<!--                        <p class="title"></p>-->
<!--                        <div class="option_date pribox1-4 mb40">  -->
<!--                            <input type="text" id="s_date" name="s_date" class="inputType160 datepickers datepicker1-2 d_start" placeholder="날짜 선택" readonly>-->
<!--                            <i class="fa-regular fa-calendar calicon" id="calicon1-1"></i>-->
<!--                            <p class="wave">~</p>-->
<!--                            <input type="text" id="e_date" name="e_date" class="inputType160 datepickers datepicker1-3" placeholder="날짜 선택" readonly>-->
<!--                            <i class="fa-regular fa-calendar calicon" id="calicon1-2"></i>-->
<!--                        </div>-->
<!--                    </div>-->
<!---->
<!--                </div>-->
            </div>

            <div class="area area2 price">
                <div class="ttl_box">
                    <p class="sub_ttl">가격 설정</p>
                </div>

                <div class="option_type flexType2 mb10">
                    <p class=" must"></p>
                    <p class="cat">근당가격</p>
                    <input type="number" name="hn_gPrice_1" id="hn_gPrice_1" placeholder="숫자만입력" class="inputType240">
                    <p class="unit ml10 ">원</p>
                </div>
                <div class="option_type flexType2 mb10">
                    <p class=" must"></p>
                    <p class="cat">기본가격</p>
                    <p class="data">10,000</p>
                    <p class="unit ml10 ">원</p>
                </div>
                <div class="option_type flexType2 mb10">
                    <p class=" notmust"></p>
                    <p class="cat">등급 A</p>
                    <input type="number" name="hn_pPrice_1" id="hn_pPrice_1" placeholder="등급의 DC가격을 입력하세요" class="inputType240" value="500">
                    <p class="unit ml10 ">원</p>
                </div>
                <div class="option_type flexType2 mb10">
                    <p class=" notmust"></p>
                    <p class="cat">등급 B</p>
                    <input type="number" name="hn_pPrice_1" id="hn_pPrice_1" placeholder="400" class="inputType240"  value="400">
                    <p class="unit ml10 ">원</p>
                </div>
                <div class="option_type flexType2 mb10">
                    <p class=" notmust"></p>
                    <p class="cat">등급 C</p>
                    <input type="number" name="hn_pPrice_1" id="hn_pPrice_1" placeholder="300" class="inputType240" value="300">
                    <p class="unit ml10 ">원</p>
                </div>
                <div class="option_type flexType2 mb10">
                    <p class=" notmust"></p>
                    <p class="cat">등급 D</p>
                    <input type="number" name="hn_pPrice_1" id="hn_pPrice_1" placeholder="200" class="inputType240" value="200">
                    <p class="unit ml10 ">원</p>
                </div>
                <div class="option_type flexType2 mb10">
                    <p class=" notmust"></p>
                    <p class="cat">등급 E</p>
                    <input type="number" name="hn_pPrice_1" id="hn_pPrice_1" placeholder="100" class="inputType240" value="0">
                    <p class="unit ml10 ">원</p>
                </div>
                <div class="option_type">
                    <p class="fontType1">* 예: 등급 할인 시 -500 입력, 증액 시 500 입력 </p>

                </div>

            </div>
            <div class="rightBox merright1-4 priceInfoBox">
                <p class="headtitle">판매 정보</p>
                <div class="buy_type_wrap" id="buyWrap" name="buyWrap">
                    <div class="buy_type">
                        <p class="notmust"></p>
                        <p class="title">구매방법1</p>
                        <p class="title2">일반구매</p>
                    </div>
                    <div class="option_box" id="optionBox" name="optionBox">
                        <div class="option_type">
                            <p class="mustStyle must"></p>
                            <p class="title">근당가격</p>
                            <input type="number" name="hn_gPrice_1" id="hn_gPrice_1" placeholder="숫자만입력" class="inputType240"> 원
                        </div>
                        <div class="option_type">
                            <p class="mustStyle must"></p>
                            <p class="title">포장가격</p>
                            <input type="number" name="hn_pPrice_1" id="hn_pPrice_1" placeholder="숫자만입력" class="inputType240" readonly> 원
                        </div>
<!--                        <div class="option_type">-->
<!--                            <p class="mustStyle must"></p>-->
<!--                            <p class="title">재고수량</p>-->
<!--                            <input type="number" name="hn_stock_1" id="hn_stock_1" placeholder="숫자만입력" class="inputType240">-->
<!--                        </div>-->
                    </div>
                </div>
<!--                <div class="buy_type_wrap">-->
<!--                    <div class="buy_type">-->
<!--                        <p class="notmust"></p>-->
<!--                        <p class="title">구매방법2</p>-->
<!--                        <p class="title2">정기구독</p>-->
<!--                        <input type="checkbox" name="hn_add_2" id="hn_add_2" class="inputCheck1" value="1">-->
<!--                    </div>-->
<!--                </div>-->
<!--                <div class="buy_type_wrap" id="buyWrap2" name="buyWrap2">-->
<!--                    <div class="option_box" id="optionBox" name="optionBox">-->
<!--                        <div class="option_type">-->
<!--                            <p class="mustStyle must"></p>-->
<!--                            <p class="title">구독 기간</p>-->
<!--                            <select name="hn_period" id="hn_period" class="selectType3">-->
<!--                                <option value="5">5개월</option>-->
<!--                                <option value="6" selected>6개월</option>-->
<!--                                <option value="7">7개월</option>-->
<!--                                <option value="8">8개월</option>-->
<!--                                <option value="9">9개월</option>-->
<!--                                <option value="10">10개월</option>-->
<!--                            </select>-->
<!--                        </div>-->
<!--                        <div class="option_type">-->
<!--                            <p class="mustStyle must"></p>-->
<!--                            <p class="title">근당가격</p>-->
<!--                            <input type="text" name="hn_gPrice_2" id="hn_gPrice_2" placeholder="숫자만입력" class="inputType240">원-->
<!--                        </div>-->
<!--                        <div class="option_type">-->
<!--                            <p class="mustStyle must"></p>-->
<!--                            <p class="title">포장가격</p>-->
<!--                            <input type="text" name="hn_pPrice_2" id="hn_pPrice_2" placeholder="숫자만입력" class="inputType240" readonly>원-->
<!--                        </div>-->
<!--                    </div>-->
<!--                </div>-->
<!--                <div class="buy_type_wrap">-->
<!--                    <div class="buy_type">-->
<!--                        <p class="notmust"></p>-->
<!--                        <p class="title">대량구매</p>-->
<!--                        <label for="burkOrder" class="burk_order_box">-->
<!--                            <input type="radio" name="hn_bigsell" id="hn_bigsell" class="burkOrderType" value="1">예-->
<!--                            <input type="radio" name="hn_bigsell" id="hn_bigsell" checked class="burkOrderType2" value="0">아니오-->
<!--                        </label>-->
<!--                    </div>-->
<!--                </div>-->
<!--            </div>-->
            <div class="rightBox merright1-5">
                <p>상세 정보</p>
                <div class=" infotype6 merimg">
                    <p class="must"></p>
                    <p>대표이미지</p>
                    <div class="thum_taker_box" id="thum_wrap" name="thum_wrap">
                        <label for="attachImg" class="photo-picker">
                            <input class="" type="file" name="attachImg" id="attachImg" multiple style="" data-ext="jpg,jpeg,png,gif" accept="image/jpeg, image/jpg, image/png, image/gif">
                            <i class="fa-solid fa-camera"></i>
                        </label>
                    </div>
                    <div id="thumbArea" name="thumbArea" class="thum_arange">
                    </div>
                </div>
<!--                <div class=" infotype7">-->
<!--                    <p class="notmust"></p>-->
<!--                    <p>첨부파일<br>(시험성적서 PDF)</p>-->
<!---->
<!--                    <div class="thum_taker_box" id="thum_wrap2" name="thum_wrap2">-->
<!--                        <label for="attachFile" class="photo-picker" >-->
<!--                            <input class="" accept="application/pdf" type="file" name="attachFile" id="attachFile" multiple style="" data-ext="pdf" accept="application/pdf">-->
<!--                            <i class="fa-solid fa-file"></i>-->
<!--                        </label>-->
<!--                    </div>-->
<!--                    <div id="thumbArea2" name="thumbArea2" class="thum_arange">-->
<!--                    </div>-->
<!---->
<!--                </div>-->
                <div class="ifbox infotype8">
                    <p class="notmust"></p>
                    <p>상세설명</p>
                        <div class="infodetail">
                            <div id="ckeditor" class="infockeditor">
                            </div>
                            <textarea id="editor_data" name="editor_data" class="ckTextArea" style="display: none;">
                            </textarea>
                        </div>
                </div>
<!--                <div class="ifbox infotype9">-->
<!--                    <p class="notmust"></p>-->
<!--                    <p>옵션</p>-->
<!--                    <div class="proop">-->
<!--                        <input type="checkbox" name="unuse" id="unuse" checked>-->
<!--                        <label for="unuse">이전 생산 약재 비활성화하기</label>-->
<!--                    </div>-->
<!--                </div>-->
            </div>
            <div class="lastBox">
                <button type="button" class="btnType3">취소</button>
                <button type="button" id="submitBtn" name="submitBtn" class="btnType4">확인</button>
            </div>
        </section>
    </div>
</form>

 
@endsection