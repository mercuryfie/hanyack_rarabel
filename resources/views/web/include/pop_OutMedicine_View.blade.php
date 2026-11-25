 <div class="common_pop_wrap out_material_wrap" id="pop_outMedicine" name="pop_outMedicine">
    <div class="common_pop_conkol out_material_con">
        <div class="area area1 flexType1 mb20">
            <p class="pop_head_title">출고하기</p>
            <i class="fa-solid fa-xmark " id="OutXbtn"></i>
        </div>
        <div class="area  flexType2 mb10">
            <p class="cat">약재명</p>
            <p class="data" id="out_hnname"></p>
        </div>
        <div class="area flexType2 mb10">
            <p class="cat">생산코드</p>
            <p class="data" id="out_prdcode"></p>
        </div>
        <div class="area  flexType2 mb10">
            <p class="cat">사유</p>
            <select name="out_reason" id="out_reason" class="select_type">
            </select>
        </div>
        <div class="area vendor mb10 flexType2-1" id="vendor4">
            <p class="cat">업체명</p>
            <div class="search_box" id="so_list">
                <input type="search" class="input_type mr10" placeholder="업체명 입력 후 엔터" id="vo_skey" name="vo_skey">
                <div class="result_box flexCol" id="vo_list" name="vo_list">
                </div>
                <p class="nodata" id="noptag2" style="display:none;">검색 결과가 없습니다.</p>
            </div>
        </div>
        <div class="area  mb10 flexType2"  id="">
            <p class="cat">단위 무게</p>
            <p class="data" id="outunitWeight"></p>
        </div>
        <div class="area price mb10 flexType2"  id="vendor6">
            <p class="cat">판매 단가</p>
            <input type="number" class="input_type" id="vo_unitprice">원
        </div>
        <div class="area  mb10 flexType2"  id="">
            <p class="cat">수량</p>
            <input type="number" class="input_type" id="out_stock">개
        </div>
        <div class="area price mb10 flexType2"  id="vendor5">
            <p class="cat">판매 총액</p>
            <input type="number" class="input_type" id="vo_price">원
        </div>
        <div class="area flexType2 mb10" >
            <p class="cat">날짜</p>
            <input type="date" class="input_date" id="out_indate">
        </div>
        <div class="area  flexType2-1 mb10">
            <p class="cat">비고</p>
            <textarea name="out_memo" id="out_memo" cols="" rows="" placeholder="비고란입니다"></textarea>

        </div>
        <div class="lastArea flexType1">
            <button class="btnType32 mr10" id="OutXbtn2">취소</button>
            <button class="btnType32-1" id="btnOutStockDo" data-hncode="" data-hpcode="" data-vcode="">확인</button>
        </div>
    </div>
</div>