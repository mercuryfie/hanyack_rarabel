/** 목록 새로고침: 서버(App\Livewire\Master\HerbList)가 현재 검색어·행 수 그대로 다시 그린다. */
function Refresh_HerbList() {
    Livewire.dispatch('herb-list-refresh');
}

$(document).ready(function() {
    // 목록·검색·더보기는 Livewire가 처리한다 (Api/Load_herbList는 CI4에서도 없던 404 API).

    $('#XBtn,#cnxl').on('click',function(e){
        $('#eventPop').hide();
    });


    $('#eventPop').on('click', function(e){
        if (e.target === this) {
            $(this).hide();
        }
    });


    //popReject 시 버튼
    $('#btn_reject').on('click',function(e){
        let hncode = $('#btn_reject').data('hncode');
        let hntype = $('#reject_issue option:selected').val();
        let hnmemo = $('#reject_memo').val();
        if((hncode=='') ||(hntype=='') ||(hnmemo=='')){
            alert('반려 사유를 확인하세요.');
        }else {
            let dataarr = {'hncode':hncode,'hntype':hntype,'hnmemo':hnmemo}
            Reject_Do(dataarr);
        }
    });

    $('#btn_close').on('click',function(e){
        Ini_popReject();
        $('#itemRejectpop').hide();
    });

    $('#closeThum').on('click',function(e){
        Ini_popThum();
        $('#thumPopCon').remove();
    });


    $('#thumPopCon').on('click', function(e) {
        if (e.target === this) {
            $(this).remove();
        }
    });

    $('#itemRejectpop').on('click', function(e) {
        if (e.target === this) {
            $(this).remove();
        }
    });


    // about popEvent
    $('#btn_cancle').on('click',function(e){
        Ini_popEvent();
        location.reload();
    });

    $(document).on('click', '[data-remove="removeBtn"]', function() {
        Ini_popEvent();
        $(this).closest('[data-add="addEvent"]').remove();
    });


    $('#yakApprove').on('click',function(e){
        let checked = $('input[name=okCheck]:checked');
        let cnt = checked.length;
        let hncode = $('input[name=okCheck]:checked').map(function() {
            return $(this).data('id');
        }).get();
        let hnisok = $('input[name=okCheck]:checked').data('status');
        // alert(hncode);
        if (cnt <=0){
            alert('승인할 약재를 선택하세요.');
        } else {
            let imi = checked.filter(function() {
                return $(this).data('status') == 100;
            }).length > 0;
            if (imi) {
                alert('이미 승인한 약재가 포함되어 있습니다.');

            } else{
                if(window.confirm("승인하시겠습니까?")==true) {

                    let restr = '';
                    checked.each(function() {
                        if(restr==''){
                            restr = $(this).data('id');
                        }else{
                            restr += ',' + $(this).data('id');
                        }
                    });

                    let dataarr = {"hncode" : restr,"hntype" : 100};
                    Approval_Do(dataarr);
                }
            }
        }
    });

    //product_cancel 처리 버튼

    $('#yakCancel').on('click',function(e){
        let checked = $('input[name=okCheck]:checked');
        let cnt = checked.length;
        let hncode = $('input[name=okCheck]:checked').map(function() {
            return $(this).data('id');
        }).get();
        let hnisok = $('input[name=okCheck]:checked').data('status');
        // alert(hncode);
        if (cnt <=0){
            alert('승인 취소할 약재를 선택하세요.');
        } else {
            let imi = checked.filter(function() {
                return $(this).data('status') == 0;
            }).length > 0;
            if (imi) {
                alert('이미 미승인 상태인 약재가 포함되어 있습니다.');

            } else{
                if(window.confirm("승인 취소하시겠습니까?")==true) {

                    let restr = '';
                    checked.each(function() {
                        if(restr==''){
                            restr = $(this).data('id');
                        }else{
                            restr += ',' + $(this).data('id');
                        }
                    });

                    let dataarr = {"hncode" : restr,"hntype" : 0};
                    Cancel_Product_Do(dataarr);
                }
            }
        }
    });

    $('#yakReject').on('click',function(e){
        let cnt = $('input[name=okCheck]:checked').length;
        if (cnt <=0){
            alert('취소하실 약재를 선택하세요.');
        } else if(cnt > 1){
            alert('반려 처리는 한개씩 가능합니다.');
        } else{
            Ini_popReject();

            let hncode = $('input[name=okCheck]:checked').data('id');
            let isok = $('input[name=okCheck]:checked').data('status');
            if(isok==1){
                alert('이미 반려 상태 입니다.');
            }else{
                $('#btn_reject').data('hncode',hncode);
                $('#itemRejectpop').show();
            }
        }
    });


    $(document).on('click','button[name="btn_isok"]',function(){
        let sn = $(this).data('sn');
        let isok = $(this).data('isok');

        console.log(sn);
        Change_Sell(sn,isok);
    });


    $(document).on('click','#btn_event',function(){
        let hncode = $('#hncode').html();
        let eType = $('#eventType').val();
        Reg_Event(hncode,eType);
    });


});

async function Reg_Event(hncode,etype){
    try {
        start_spinner();
        let url = APIURL + '/Insert_Product_Event';
        let dataarr = { "code":hncode, "etype": etype };
        let result = await Load_API(url,dataarr);
        if(result.get('status')=='NoLogin'){
            go_login();
        }else if(result.get('status')=='ok'){
            let type_str = '';
            let html = '';
            if(etype==1){
                type_str = '인기 약재';
            }else if(etype==2){
                type_str = '추천 약재';
            }else if(etype==3) {
                type_str = '신규 약재';
            }
            let hnname = $('#hnname').html();
            console.log(result.get('data').sn);
            html = ` 
                <tr id="node_${result.get('data').sn}">
                    <td class="hncode" name="hncode" >${hncode}</td>
                    <td class="hnname"  >${hnname}</td>
                    <td class="" >${type_str}</td>
                    <td class="delete">
                        <i class="fa-solid fa-xmark " name="btn_eDelete" data-code="${hncode}"></i>
                    </td> 
                </tr>
            `;
            $('#eventlist').append(html);
        }else{
            Make_Toast(result.get('message'));
        }
        stop_spinner();
    } catch (error) {
        Make_Toast('오류가 발생하였습니다. 다시 시도하여주세요.\n[ERROR : ' + error + '}');
        stop_spinner();
    }
}



async function Change_Sell(sn,isok){
    try {
        start_spinner();
        let url = APIURL + '/Update_Product_isSale';
        let dataarr = { "sn":sn, "issale": isok };
        let result = await Load_API(url,dataarr);
        if(result.get('status')=='NoLogin'){
            go_login();
        }else if(result.get('status')=='ok'){
            // 상태·버튼 표시는 서버가 다시 그린다 (jQuery로 직접 바꾸면 다음 Livewire 갱신 때 되돌아감).
            Refresh_HerbList();
        }else{
            Make_Toast(result.get('message'));
        }
        stop_spinner();
    } catch (error) {
        Make_Toast('오류가 발생하였습니다. 다시 시도하여주세요.\n[ERROR : ' + error + '}');
        stop_spinner();
    }
}


async function Reject_Do(dataarr) {
    try {
        start_spinner();
        let url = APIURL + '/Update_Product_Reject';
        let result = await Load_API(url,dataarr);
        if(result.get('status')=='NoLogin'){
            go_login();
        }else if(result.get('status')=='ok'){
            Ini_popReject();
            $('#itemRejectpop').hide();
            alert('해당 약재를 반려했습니다.');
            Refresh_HerbList();
        }else{
            alert(result.get('message'));
        }
        stop_spinner();
    } catch (error) {
        alert('오류가 발생하였습니다. 다시 시도하여주세요.\n[ERROR : ' + error + '}');
        stop_spinner();
    }
}

async function Approval_Do(dataarr) {
    try {
        start_spinner();
        let url = APIURL + '/Update_Product_IsOk';
        let result = await Load_API(url,dataarr);
        if (result.get('status') == 'NoLogin') {
            go_login();
        }else if(result.get('status') == 'ok') {
            alert('해당 약재를 승인했습니다.');
            Refresh_HerbList();
        }else{
            alert(result.get('message'));
        }
        stop_spinner();
    } catch (error) {
        alert('오류가 발생하였습니다. 다시 시도하여주세요.\n[ERROR : ' + error + '}');
        stop_spinner();
    }
}

async function Cancel_Product_Do(dataarr) {
    try {
        start_spinner();
        let url = APIURL + '/Update_Product_IsOk';
        let result = await Load_API(url, dataarr);
        if (result.get('status') == 'NoLogin') {
            go_login();
        } else if (result.get('status') == 'ok') {
            alert('해당 약재를 승인 취소 하였습니다.');
            Refresh_HerbList();
        } else {
            alert(result.get('message'));
        }
        stop_spinner();
    } catch (error) {
        alert('오류가 발생하였습니다. 다시 시도하여주세요.\n[ERROR : ' + error + '}');
        stop_spinner();
    }
}

function Ini_popReject(){
    $('#reject_issue').val(0);
    $('#reject_memo').val('');
    $('#btn_reject').data('hncode','');
}

function Ini_popThum(){
    $('#thumPopCon').data('hncode','');
}

function Ini_popEvent(){
    $('[data-hncode]').data('hncode','');
    $('[data-type]').data('type','');
    $('#thumPopCon').data('hncode','');
    $('#miname').val('');
    $('#hncode').val('');
    $('#hnname').val('');
}


function INI_Form(){
    $('#herbtable').empty();
}

function imageload(fname){
    let url = '/assets/product/image/' + fname;
    $('#hn_thum').attr('src',url);
    // $('#hn_thum').src = url;
    $('#thumPopCon').show();
}

function pdfload(fname){
    let url = '/assets/product/data/' + fname;
    window.open(url);
}

function go_itemDetail(hn_code) {
    let url = '/Product/itemDetail/' + hn_code;
    window.open(url, '_blank');
}

async function setEvent(miname,hncode, hnname) {
    Form_ini2();
    try {
        start_spinner();
        let html = await setEvent_Data(hncode);
        if(html=='') {
            $('#miname').text(miname);
            $('#hncode').text(hncode);
            $('#hnname').text(hnname);
        }else{
            $('#miname').text(miname);
            $('#hncode').text(hncode);
            $('#hnname').text(hnname);
            $('#eventlist').append(html);
        }

        $('#eventPop').show();
        stop_spinner();

    } catch (error) {
        Make_Toast('오류가 발생하였습니다. 다시 시도하여주세요.[ERROR : ' + error + '}');
        stop_spinner();
    }
}


async function setEvent_Data(hncode){
    let html = '';
    try{
        start_spinner();
        let dataarr = {"code" : hncode};
        let url = APIURL + '/Load_ProductEvent';
        let result = await Load_API(url,dataarr);
        if (result.get('status') == 'NoLogin') {
            go_login();
        }else if(result.get('status') == 'ok') {
            let data = result.get('data');
            let arr = (data && data.list) ? data.list : [];
            console.log(arr);
            let Cnt = arr.length;
            if(Cnt > 0){
                $.each(arr, function(index, el) {
                    console.log(el.sn);
                    console.log(el.fk_hncode);
                    console.log(el.f_type);
                    let eventTypeStr = '';
                    if (el.f_type == 1) {
                        eventTypeStr += '인기 약재';
                    } else if (el.f_type == 2) {
                        eventTypeStr += '추천 약재';
                    } else if (el.f_type == 3) {
                        eventTypeStr += '신규 약재';

                    }
                    html += `
                            <tr name="addEvent${el.sn}" id="" data-sn="">
                                <input type="hidden" name="ftype" value="${el.f_type}">
                                <input type="hidden" name="sn" value="${el.sn}">
                                <td class="herbCode" name="hncode">`+el.fk_hncode+`</td>
                                <td class="herbCode" name="hnname">`+el.fk_mdname+`</td> 
                                <td class="herbCode" name="ftypeStr"  >${eventTypeStr}</td> 
                                <td class="herbCode" onclick="delete_Event(${el.sn});">
                                <i class="fa-solid fa-xmark"></i> 
                                </td> 
                            </tr>
                            
                        `;
                });
            }
            $('#popcart').css('display','flex');
        } else {
            Make_Toast(result.get('message'));
        }
        stop_spinner();

    }catch(error){
        alert('오류가 발생하였습니다. 다시 시도하여주세요.\n[ERROR : ' + error + '}');
        stop_spinner();
    }
    return html;
}

function delete_Event(sn){
    $('tr[name="addEvent' + sn + '"]').remove();
}



function Form_ini2(){
    $('#miname').text('');
    $('#hncode').text('');
    $('#hnname').text('');
    $('#eventType').val('1');
    $('#eventlist').empty();
}