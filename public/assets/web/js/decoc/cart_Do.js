$(document).ready(function() {

    // 1. 전체 선택 체크박스
    $(document).on('change', '#check_all', function () {
        $('.chkproduct, .chkmaker').prop('checked',$(this).prop('checked'));
        updateTotalCartPrice(); // 전체 선택/해제 시 총액 갱신
    });

    // 2. 개별 상품 체크박스
    $(document).on('change', '.chkproduct', function () {
        const $box =$(this).closest('.clbox');

        const totalCount = $box.find('.chkproduct').length;
        const checkedCount = $box.find('.chkproduct:checked').length;
        $box.find('.chkmaker').prop('checked', totalCount > 0 && totalCount === checkedCount);

        const allProductCount = $('.chkproduct').length;
        const allCheckedCount = $('.chkproduct:checked').length;
        $('#check_all').prop('checked', allProductCount > 0 && allProductCount === allCheckedCount);

        // 체크 상태 변경 시 총액 재계산
        updateTotalCartPrice();
    });

    // 3. 업체별(제조사) 체크박스
    $(document).on('change', '.chkmaker', function(e) {
        let code = $(this).attr('data-code');
        let chk_name = 'chk_' + code;
        let isChecked = $(this).is(':checked');$('input[type="checkbox"][name="' + chk_name + '"]').prop('checked', isChecked);

        // 전체 선택 체크박스 상태 갱신
        const allProductCount = $('.chkproduct').length;
        const allCheckedCount = $('.chkproduct:checked').length;
        $('#check_all').prop('checked', allProductCount > 0 && allProductCount === allCheckedCount);

        updateTotalCartPrice();
    });

    let today = addDays(3);
    $("#p_deli_date").val(today).attr("min", today);

    $("#p_deli_date").on("click", function () {
        if (this.showPicker) {
            this.blur();
            this.showPicker();
        }
    });

    $('#Xbtn,#Xbtn2').on('click',function(e){
        $('#pop_del_order').hide();
        $('#pop_confirm_odr').hide();
    });

    $(document).on('click','#btn_delEdit',function(e){
        let url = '/Mydecoc/deliveryInfo';
        $(location).attr("href", url);
    });

    $(document).on('click','#btn_cartOrder',async function(e){
        let orderList = [];
        $('input.chkproduct:checked').each(function () {
            let nsn  = $(this).data('sn');
            let code  = $(this).data('code');
            let cnt   = $(this).closest('.goodsbox').find('.price_cnt').html();
            let delidate = $('#p_deli_date').val();
            orderList.push({code: code, cnt: cnt, cartsn: nsn, delidate: delidate});
        });

        let Cnt = orderList.length;
        if(Cnt <= 0){
            Make_Toast('주문하실 약재를 선택하세요.');
        } else if(window.confirm('주문하시겠습니까?') == true){
            let response = await Model.decoc_m.Add_Decoc_OrderByCart(orderList);
            if(response.total > 0){
                Ini_Form();
                Load_Data(Make_Option());
                $('#pop_confirm_odr').show();
            }
        }
    });

    $(document).on('click','.dltbtn',function(e){
        let sn = $(this).data('sn');$('#cart_del').data('sn', sn);
        $('#pop_del_order').show();
    });

    $(document).on('click','.close_dltmer',function(e){$('#cart_del').data('sn', '');
        $('#pop_del_order').hide();
    });

    $(document).on('click','#cart_del',async function(e){
        let sn = $(this).data('sn');
        const params = {sn: sn};
        let response = await Model.decoc_m.Del_Decoc_Cart(params);
        if(response.effect > 0){
            $('#pop_del_order').hide();
            Ini_Form();
            Load_Data(Make_Option());
            Make_Toast('삭제 완료 하였습니다.');
        }
    });

    Load_Data(Make_Option());

});

function Make_Option(){
    return {
        page : $('#pageArea').data('page')
    };
}

// 낱개/박스 공통 수량 감소 (1단위씩)
function price_minus(form, price){
    let cntClass = $(form).closest('.cartcounter').find('.price_cnt');
    let now_cnt = Number(cntClass.html()) || 0;
    let new_cnt = now_cnt - 1;
    if (new_cnt < 1) new_cnt = 1; // 최소 1개(박스) 유지

    let new_price = new_cnt * Number(price);
    cntClass.html(new_cnt);

    let tclass = $(form).closest('.count_boxy2w').find('.left .tPrice');
    tclass.data('tprice', new_price);
    tclass.html(Number(new_price).toLocaleString() + '원');

    updateTotalCartPrice();
}

// 낱개/박스 공통 수량 증가 (1단위씩)
function price_plus(form, price){
    let cntClass = $(form).closest('.cartcounter').find('.price_cnt');
    let now_cnt = Number(cntClass.html()) || 0;
    let new_cnt = now_cnt + 1;

    let new_price = new_cnt * Number(price);
    cntClass.html(new_cnt);

    let tclass = $(form).closest('.count_boxy2w').find('.left .tPrice');
    tclass.data('tprice', new_price);
    tclass.html(Number(new_price).toLocaleString() + '원');

    updateTotalCartPrice();
}

function Ini_Form(){
    $('#cartlist').empty();
    $('#totalprice').text('총 0원').data('tprice', 0);
}

async function Load_Data(params) {
    let response = await Model.decoc_m.Load_Decoc_Cart(params);
    let html = '';
    if(response.total > 0){
        $('#cartlist').prepend(`
            <div class="area1 flexType2">
                <input type="checkbox" name="check_all" id="check_all" class="mr10" checked>
                <p class="text">전체</p>
            </div>
        `);
        $.each(response.list, function (index, el) {
            let subhtml = '';
            $.each(el.list, function (index, sub){
                let lowhtml = sub.LowCnt <= 0 ? `<span class="lowest">최저가</span>` : '';
                let strUnit = '';
                let cntUnit = 0;
                let totalPrice = 0;
                let priceUnit = 0;
                let strUnitPrice = '';

                if(sub.hn_package_type == 1){
                    // [낱개]
                    strUnit = '단위 : 개';
                    cntUnit = parseInt(sub.t_cnt);
                    priceUnit = parseInt(sub.t_gPrice);
                    totalPrice = priceUnit * cntUnit;
                    strUnitPrice = '단위당 가격 : ' + number_format(priceUnit || 0) + '원';
                } else {
                    // [박스]
                    strUnit = '단위 : 박스 [박스당 ' + sub.hn_package_cnt + '개]';
                    cntUnit = parseInt(sub.t_cnt);
                    priceUnit = parseInt(sub.t_gPrice) * parseInt(sub.hn_package_cnt); // 1박스 단가
                    totalPrice = priceUnit * cntUnit;
                    strUnitPrice = '단위당 가격 : ' + number_format(priceUnit || 0) + '원';
                }

                subhtml += `
                    <div class="cartgds cartgoods1-2" id="sub_${sub.sn}">
                        <div class="goodsbox flexType4">
                            <div class="goodsleft flexType4">
                                <input type="checkbox" class="chkproduct" name="chk_${sub.macode}" data-sn="${sub.sn}" data-code="${sub.hncode}" data-ptyp="${sub.ptype}" checked>
                                <div class="imgBox">
                                    <img class="cartgoodsimg" src="${PRODUCT_IMG_URL}/${sub.thumnail}" alt="img">
                                </div> 
                            </div>
                            <div class="goodsright">
                                <div class="goodsttl flexType3">
                                    <div class="goodsttl1-1 flexType4">
                                        <p class="hbname">[${sub.n_value}] ${sub.hnname} ${sub.w_name}</p>
                                        ${lowhtml}
                                    </div> 
                                </div>
                                <p class="option">${sub.hn_option}</p>
                                <div class="count_boxy2w flexType3">  
                                  <div class="right"> 
                                    <div class="right2 flexType3">
                                        <p class="title">${strUnit}</p>
                                        <div class="cartcounter flexType3">
                                            <i class="fa-solid fa-minus" onclick="price_minus(this, '${priceUnit}')"></i>  
                                            <p class="price_cnt" data-nprice="${priceUnit}">${cntUnit}</p>
                                            <i class="fa-solid fa-plus" onclick="price_plus(this, '${priceUnit}')"></i> 
                                        </div>
                                    </div>
                                    <div class="right2 flexType3">
                                        <p class="title">${strUnitPrice}</p> 
                                    </div>
                                  </div>
                                  <div class="left flexType4"> 
                                    <p class="tPrice" data-tprice="${totalPrice}">${number_format(totalPrice || 0)}원</p>  
                                  </div>  
                                </div> 
                            </div>
                        </div>
                    </div>
                `;
            });

            html += ` 
            <div class="clbox cartleft1-1">
                <div class="cartgds cartgoods1-1 flexType3">  
                    <div class="area2 flexType3"> 
                        <div class="flexType2"> 
                            <input type="checkbox" class="chkmaker" data-code="${el.macode}" checked>
                            <p class="h_name">${el.maname}</p>  
                        </div>
                        <i class="fa-solid fa-xmark" id="Xbtn"></i>
                    </div>  
                </div>
                ${subhtml}
            </div>
            `;
        });
    } else {
        html = `
            <div class="emptyCart">
                <i class="fa-solid fa-circle-info"></i>
                <p class="msg">장바구니에 담긴 상품이 없습니다</p>
            </div>
        `;
    }
    $('#cartlist').append(html);
    $('#check_all, .chkproduct, .chkmaker').prop('checked', true);

    // 초기 화면 총액 계산
    updateTotalCartPrice();
}

function morelist(key){
    let url = '/Product/pList?lp=2&skey=' + key;
    $(location).attr('href', url);
}

// 전체 결제예정금액 계산 함수
function updateTotalCartPrice() {
    let total = 0;
    $('.chkproduct:checked').each(function () {
        let price = $(this).closest('.cartgds').find('.tPrice').data('tprice') || 0;
        total += Number(price);
    });
    $('#totalprice').data('tprice', total);
    $('#totalprice').html('총 ' + Number(total).toLocaleString() + '원');
}