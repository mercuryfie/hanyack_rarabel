/**
 * 거래명세서에 담을 거래코드. 페이지를 넘겨도 유지된다(체크 상태를 여기서 기억).
 * 검색 조건이 바뀌면(기간·검색) 새 결과이므로 비운다 — Clear_Selection().
 */
const SelectedTrades = new Set();

function Update_Selection_View(){
    const $rows = $('#dataList input[name="chkTrade"]');
    $('#chkTradeAll').prop('checked', $rows.length > 0 && $rows.length === $rows.filter(':checked').length);
    $('#selCnt').text(SelectedTrades.size);
}

function Clear_Selection(){
    SelectedTrades.clear();
    $('#dataList input[name="chkTrade"]').prop('checked', false);
    Update_Selection_View();
}

$(document).ready(function(){

    $(document).on('click','button[name="btnLinkPaging"]',function(){
        $('#pageArea').data('page',$(this).data('page'));
        Ini_Form();
        Make_Html(Make_Option());
    });

    $("#sdate , #edate").on("click", function () {
        if (this.showPicker) {
            this.blur();
            this.showPicker();
        }
    });

    $('#skey').on('keypress',function(e){
        if (e.which === 13 || e.keyCode === 13) {
            Clear_Selection();
            $('#pageArea').data('page',1);
            Ini_Form();
            Make_Html(Make_Option());
        }
    });

    // 거래명세서: 체크한 거래(모든 페이지)만 출력한다. 조회 조건은 머리말(대상·구분·보고기간) 표시용으로 함께 넘긴다.
    $(document).on('click','button[name="prn_statement"]',function(){
        const tcodes = [...SelectedTrades];
        if (tcodes.length === 0) {
            Make_Toast('거래명세서에 출력할 거래를 선택하세요.');
            return;
        }
        const o = Make_Option();
        const qs = new URLSearchParams({ sdate: o.sdate || '', edate: o.edate || '', stype: o.stype || '', vendor: o.vendor || '', skey: o.skey || '', tcodes: tcodes.join(',') });
        openPopup('/Mypharm/herbstatement?' + qs.toString(), 1200, 800, 'prnPackage');
    });

    // 전체 선택 / 해제 (현재 페이지의 행) — 다른 페이지에서 고른 것은 그대로 둔다
    $(document).on('change', '#chkTradeAll', function () {
        const on = this.checked;
        $('#dataList input[name="chkTrade"]').each(function () {
            this.checked = on;
            on ? SelectedTrades.add(this.value) : SelectedTrades.delete(this.value);
        });
        Update_Selection_View();
    });
    $(document).on('change', '#dataList input[name="chkTrade"]', function () {
        this.checked ? SelectedTrades.add(this.value) : SelectedTrades.delete(this.value);
        Update_Selection_View();
    });
    $(document).on('click', '#btnClearSel', function () {
        Clear_Selection();
    });

    $('.period').on('click',function(e){
        e.preventDefault();
        $('.period').removeClass('active');
        $(this).addClass('active');

        const today = new Date();
        let startDate = new Date();
        let endDate = new Date();

        const periodText = $(this).text();

        switch (periodText) {
            case '오늘':
                startDate = today;
                endDate = today;
                break;
            case '1주일':
                startDate = new Date(today);
                startDate.setDate(today.getDate() - 6);
                endDate = today;
                break;
            case '1개월':
                startDate = new Date(today);
                startDate.setMonth(today.getMonth() - 1);
                startDate.setDate(startDate.getDate() + 1);
                endDate = today;
                break;
            case '3개월':
                startDate = new Date(today);
                startDate.setMonth(today.getMonth() - 3);
                startDate.setDate(startDate.getDate() + 1);
                endDate = today;
                break;
            case '6개월':
                startDate = new Date(today);
                startDate.setMonth(today.getMonth() - 6);
                startDate.setDate(startDate.getDate() + 1);
                endDate = today;
                break;
            case '전체':
                startDate = '';
                endDate = '';
                break;
            default:
                startDate = today;
                endDate = today;
        }

        $('#sdate').val(startDate ? formatDate(startDate) : '');
        $('#edate').val(endDate ? formatDate(endDate) : '');
        Clear_Selection();
        $('#pageArea').data('page',1);
        Ini_Form();
        Make_Html(Make_Option());
    });

    $('#btnTSearch').on('click',function(){
        Clear_Selection();
        $('#pageArea').data('page',1);
        Ini_Form();
        Make_Html(Make_Option());
    });


    const today = new Date();
    $('#sdate').val(formatDate(today));
    $('#edate').val(formatDate(today));
    Make_Html(Make_Option());
});


function Make_Option(){
    return {
        'page' : $('#pageArea').data('page'),
        'pCnt' : $('#pageArea').data('pcnt'),
        'sdate' : $('#sdate').val(),
        'edate' : $('#edate').val(),
        'stype' : $('#stype').val(),
        'vendor' : $('#vendor').val(),
        'skey' : $('#skey').val()
    };
}

async function Make_Html(params){
    const response = await Model.pharm_m.Load_Pharm_Medicine_TradeList(params);
    console.log(response);
    const list = response.list;
    const listCnt = response.total;
    const nPage = response.nPage;
    const totalCnt = response.totalRs
    let html = '';
    if(listCnt > 0) {
        $.each(list, function (index, el) {
            let strstock = (el.logtype ==1) ? '구매' : '판매';

            html += `
                 <tr>
                    <td>
                        <input type="checkbox" name="chkTrade" class="" value="${el.tcode}" ${SelectedTrades.has(el.tcode) ? 'checked' : ''}>
                    </td>
                    <td>${el.reg_date}</td>
                    <td>${strstock}</td>
                    <td>${el.hnname}</td> 
                    <td>${el.ve_name}</td>  
                    <td>${formatWeight(el.quantity || 0)}</td>
                    <td>${number_format(el.unit_price || 0)}원</td>
                    
                    <td>-</td>  
                    <td>${number_format(el.price || 0)}원</td>
                    <td>${el.reg_date}</td> 
                    <td>${el.tcode}</td>  
                </tr>
           `;
        });
    }else{
        html = `<tr><td colspan="11">검색된 정보가 없습니다.</td>`;
    }
    $('#dataList').append(html);
    Update_Selection_View(); // 이 페이지에서 이미 고른 행 반영 (머리 체크박스·선택 건수)
    let options = {
        page : $('#pageArea').data('page'),
        total : totalCnt,
        perpage : $('#pageArea').data('pcnt'),
        bname : 'btnLinkPaging'
    }
    $('#totalRs').html(totalCnt);
    $('#pageArea').html(Make_Page_Html('simple',options));
    $('#pageArea').data('page',nPage);
}

function Ini_Form(){
    $('#dataList').empty();
    $('#chkTradeAll').prop('checked', false);
}































