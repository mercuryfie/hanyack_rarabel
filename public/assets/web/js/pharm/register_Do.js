let theEditor = null;
$(document).ready(async function() {
    await EditorService.init("#ckeditor");
    MainFrame.init();
});


const MainFrame = {
    init(){
        this.bindEvents();
    },
    bindEvents(){
        let self = this;
        $(document).on('click', 'button[name="btnSearchHD"]', function() {
            const word = $(this).data('word');
            const params = { word: word, target: 1 };
            $(this).addClass("checkedGreen");
            self.loadMedicine(params);
        });

        $(document).on('click', 'button[name="btnSelectHD"]', function() {
            const mdcode = $(this).data('mdcode');
            const mdMediName = $(this).data('mdmediname');
            const params = { mdcode: mdcode };
            self.loadOption1(params);
            self.loadOption2(params);
            $('#HDName, #tHdName').html(mdMediName);
            $('#HD_List').empty().hide();
        });

        $("#txtHD").on("keypress", function (e) {
            if (e.which === 13 || e.keyCode === 13) {
                const word = $('#txtHD').val().trim();
                if (word === '') {
                    alert('검색어를 입력하세요.');
                    $('#txtHD').focus();
                    return;
                }
                const params = { word: word, target: 2 };
                self.loadHerb(params);
            }
        });

        $(document).on('click','#beforeHninfo',function(){
            $('#HD_List2').toggle();
        });

        $("#txtHD").on('focusin',function () {
            self.reset1();
        });

        $("#txtHD").on('focusout',function () {
            self.reset2();
        });

        $(document).on('click','button[name="btnBeforeHD"]',function(){
            const hncode = $(this).data('hncode');
            if (hncode) {
                let params = {hncode : hncode};
                self.loadMedicine(params);
            }
        });

        $('#hnPackageType').on('change', function() {
            if ($(this).val() == 2) {
                $('#hnPCntArea').show();
            } else {
                $('#hnPCntArea').hide();
            }
        });

    },
    async loadHerb(params){
        const response = await Model.common_m.Load_Herb_Info(params);
        this.renderHerb(response);
    },
    async loadOption1(params){
        const response = await Model.common_m.Load_Medicine_Option1(params);
        this.renderOption1(response);
    },
    async loadOption2(params){
        const response = await Model.pharm_m.Load_Pharm_Medicine_SearchByMdcode(params);
        this.renderOption2(response);
    },
    async loadMedicine(params){
       const response = await Model.pharm_m.Load_Pharm_Medicine_Info(params);
       this.renderMedicine(response);
    },
    reset1(){
        $('#HDName, .HDName').text('-');
        $('#mdcode, #medicode, #mdname, #txtHD').val('');
        $('#HD_List').empty().hide();
        $('#gubun1').empty().append('<option value="0" selected disabled>옵션없음</option>');
        $('#HD_List2').empty().hide();
        $('#beforeHninfo').html('본초를 검색하세요.');
        $('#o_option2').val('0');
        $('#o_weight').val('0');
        $('#hnPackageCnt').val('');
        $('#hnPCntArea').hide();
        $('#hnPackageType').val('');
        $('#o_nation').val('0');
        $('#btnIsTaxOk ,#btnIsTaxNo').removeClass('active');
    },
    reset2(){
        $('#HDName').html('-');
        $('#txtHD, #mdcode, #medicode, #mdname').val('');
        $('.btn_cho').removeClass('checkedGreen');
    },
    renderHerb(response){
        let list = response.list;
        let tcnt = response.total;
        let html = '';
        if (tcnt > 0) {
            $.each(list, function (index, el) {
                html += `<button class="herboption" type="button" name="btnSelectHD" data-mdcode="${el.mdCode}" data-mdmediname="${el.mdMediName}" data-mdmedi="${el.mdMedi}">${el.mdMediName}[${el.mdCode}]</button>`;
            });
            $('#HD_List').empty().append(html).css('display', 'flex');
        }
    },
    renderOption1(response){
        let option = response.list;
        let ocnt = response.total;
        let html = '';

        if (ocnt > 0) {
            html = '<option value="" selected>선택하세요.</option>';
            $.each(option, function (index, el) {
                html += `<option value="${el.t1_code}">${el.t1_value}</option>`;
            });
        } else {
            html = '<option value="" selected disabled>옵션없음</option>';
        }
        $('#gubun1').empty().append(html);
    },
    renderOption2(response){
        let list = response.list;
        let ccnt = response.total;
        let html1 = '';
        if (ccnt > 0) {
            $.each(list, function (index, el) {
                html1 += `<button class="herboption" type="button" name="btnBeforeHD" data-hncode="${el.hn_code}">${el.hn_name}[약재코드:${el.hn_code}]</button>`;
            });
            $('#HD_List2').html(html1);
            $('#beforeHninfo').html('이전 등록 약재를 선택하세요.');
        } else {
            $('#HD_List2').empty();
            $('#beforeHninfo').html('등록된 이전 약재 정보 없습니다.');
        }
    },
    renderMedicine(response){
        let tcnt = response.total;
        let list = response.list;
        if(tcnt > 0){
            if(list.t1_code) $('#gubun1').val(list.t1_code);
            if(list.t2_code) $('#o_option2').val(list.t1_code);
            if(list.w_code) $('#o_weight').val(list.w_code);
            if(list.hn_package_type) {
                if(list.hn_package_type==2){
                    $('#hnPackageType').val(list.hn_package_type);
                    $('#hnPackageCnt').val(list.hn_package_cnt);
                    $('#hnPCntArea').show();
                }else{
                    $('#hnPackageType').val(list.hn_package_type);
                    $('#hnPackageCnt').val('');
                    $('#hnPCntArea').hide();
                }
            }
            if(list.n_key) $('#o_nation').val(list.n_key);
            if(list.is_taxable==0){
                $('#btnIsTaxOk').removeClass('active');
                $('#btnIsTaxNo').addClass('active');
            }else{
                $('#btnIsTaxOk').addClass('active');
                $('#btnIsTaxNo').removeClass('active');
            }
            $('#HD_List2').hide();
        }

    }
};