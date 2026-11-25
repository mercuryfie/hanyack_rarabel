$(document).ready(function() {
    MainFrame.init();
    InStockModal.init();
    OutStockModal.init();
    ProdHerbModal.init();
    PriceEditModal.init();
    // 목록은 서버(Livewire: App\Livewire\Pharm\ProdList)가 처음부터 그려서 내려준다.
});

const MainFrame = (() => {
    let el = null;
    let self = null;

    return {
        $el: {},
        init: function() {
            this.$el = {
                hncode: $('#hncode'),
                hnname: $('#hnname'),
                // #dataList 내용은 Livewire가 다시 그리므로 이벤트는 document에 위임한다.
                list: $(document),
                prod_herb: $('#prod_herb'),
                defaultPriceA: $('#gradea'),
                defaultPriceB: $('#gradeb'),
                defaultPriceC: $('#gradec'),
                defaultPriceD: $('#graded'),
                defaultPriceE: $('#gradee'),
            };
            el = this.$el;
            self = this;

            self.bindEvents();
        },

        bindEvents: function() {
            el.list.on('click', '#dataList button[name="InProduct"]', function() {
                const hpcode = $(this).data('hpcode');
                InStockModal.open({
                    hncode: el.hncode.text().trim(),
                    hnname: el.hnname.text().trim(),
                    hpcode: hpcode,
                    wname: el.prod_herb.data('wname')
                });
            });

            el.list.on('click', '#dataList button[name="OutProduct"]', function() {
                const hpcode = $(this).data('hpcode');
                OutStockModal.open({
                    hncode: el.hncode.text().trim(),
                    hnname: el.hnname.text().trim(),
                    hpcode: hpcode,
                    wname: el.prod_herb.data('wname')
                });
            });

            el.list.on('click', '#dataList button[name="btnPrdExam"]', function() {
                const hpcode = $(this).data('hpcode');
                ExamViewer.open(hpcode);
            });

            el.list.on('click', '#dataList button[name="btnPrdLog"]', function() {
                const hpcode = $(this).data('hpcode');
                const dataHncode = $(this).data('hncode');
                const name = el.hnname.text();
                Nav.move('/medicineLog', { hp: hpcode, hn: dataHncode, nm: name }, { requireAuth: true });
            });

            el.list.on('click', '#dataList button[name="btnEditPrice"]', function() {
                const hpcode = $(this).data('hpcode');
                PriceEditModal.open({
                    hpcode: hpcode,
                    hncode : el.hncode.text().trim(),
                    wvalue: el.prod_herb.data('wvalue'),
                    priceA: el.defaultPriceA.val(),
                    priceB: el.defaultPriceB.val(),
                    priceC: el.defaultPriceC.val(),
                    priceD: el.defaultPriceD.val(),
                    priceE: el.defaultPriceE.val()
                });
            });

            el.list.on('click','#dataList button[name="btnPrdBarcode"]',function(){
                const hncode = $(this).data('code');
                prdBarcodePreview(hncode)
            });

            // 페이징 버튼은 Livewire(wire:click="goPage(n)")가 처리한다.

            el.prod_herb.on('click', function() {
                ProdHerbModal.open({
                    hnname: $(this).data('hnname'),
                    wvalue: $(this).data('wvalue')
                });
            });
        },

        /**
         * 목록 새로고침. 서버의 App\Livewire\Pharm\ProdList::refreshList()가 실행되고 표가 다시 그려진다.
         * resetPage: true 이면 1페이지로 이동.
         */
        loadList: function({ resetPage = false } = {}) {
            Livewire.dispatch('prod-list-refresh', { resetPage });
        }
    };
})();

const InStockModal = (() => {
    let el = null;
    let self = null;

    return {
        $el: {},
        vars: {
            hncode: '',
            hpcode: '',
            vcode: ''
        },
        init: function() {
            this.$el = {
                wrap: $('#pop_inMedicine'),
                hnname: $('#in_hnname'),
                prdcode: $('#in_prdcode'),
                reason: $('#in_reason'),
                unitWeight: $('#unitWeight'),
                indate: $('#in_indate'),
                stock: $('#in_stock'),
                stockType: $('#in_stockType'),
                memo: $('#in_memo'),
                vkey: $('#v_skey'),
                vlist: $('#v_list'),
                vprice: $('#v_price'),
                vunitprice: $('#v_unitprice'),
                vendors: $('#vendor1, #vendor2, #vendor3'),
                btnSubmit: $('#btnInStockDo'),
                btnClose: $('#InXbtn, #InXbtn2')
            };
            el = this.$el;
            self = this;

            self.bindEvents();
        },

        bindEvents: function() {
            el.btnClose.on('click', function() {
                self.close();
            });

            el.reason.on('change', function() {
                if ($(this).val() === '1') {
                    el.vendors.css('display', 'flex');
                    el.vkey.focus();
                } else {
                    el.vendors.hide();
                    self.resetVendor();
                }
            });

            el.vkey.on('keypress', async function(e) {
                if (e.which === 13 || e.keyCode === 13) {
                    const skey = $(this).val().trim();
                    if (!skey) {
                        Make_Toast('업체명을 입력하세요.');
                        return;
                    }
                    const response = await Model.pharm_m.Load_Pharm_VendorForSearch({ skey });
                    self.renderVendorList(response.list || []);
                }
            });

            el.vlist.on('click', '.btnVendor', function() {
                const $target = $(this);
                self.vars.vcode = $target.data('vcode');
                el.vkey.val($target.text()).removeClass('active');
                el.vlist.removeClass('active').empty();
            });

            el.btnSubmit.on('click', function() {
                self.submit();
            });
        },

        open: function(data) {
            stopScroll();
            self.reset();

            self.vars.hncode = data.hncode || '';
            self.vars.hpcode = data.hpcode || '';
            el.hnname.html(data.hnname || '');
            el.unitWeight.html(data.wname || '');
            el.prdcode.html(self.vars.hpcode);

            el.reason.html(Medicine_InStock_Reason_Html());
            el.wrap.show();
        },

        close: function() {
            startScroll();
            self.reset();
            el.wrap.hide();
        },

        reset: function() {
            self.vars = { hncode: '', hpcode: '', vcode: '' };
            el.hnname.text('');
            el.reason.val('');
            el.indate.val(formatDate(new Date()));
            el.stock.val('');
            el.stockType.val(1);
            el.memo.val('');
            el.vendors.hide();
            self.resetVendor();
        },

        resetVendor: function() {
            self.vars.vcode = '';
            el.vlist.empty().removeClass('active');
            el.vkey.val('').removeClass('active');
            el.vprice.val('');
            el.vunitprice.val('');
        },

        renderVendorList: function(list) {
            if (list.length > 0) {
                const html = list.map(item => `
                    <div class="v_box">
                        <a href="javascript:void(0);" class="data btnVendor" data-vcode="${item.ve_code}">${item.ve_name}</a>
                    </div>
                `).join('');
                el.vkey.addClass('active');
                el.vlist.addClass('active').html(html);
                $('#noptag').hide();
            } else {
                el.vkey.removeClass('active');
                el.vlist.removeClass('active').empty();
                $('#noptag').show();
            }
        },

        submit: async function() {
            if (!self.vars.hncode || !self.vars.hpcode) {
                Make_Toast('약재정보를 확인하세요.');
                return;
            }

            const reasonVal = el.reason.val();
            if (!reasonVal) {
                Make_Toast('입고사유를 선택하세요.');
                el.reason.focus();
                return;
            }

            const vpriceVal = el.vprice.val();
            const vunitpriceVal = el.vunitprice.val();
            if (reasonVal === '1') {
                if (!self.vars.vcode) {
                    Make_Toast('구매 사유에서 매입업체명 검색은 필수항목입니다.');
                    return;
                }
                if (!vpriceVal) {
                    Make_Toast('구매 사유에서 매입가격은 필수항목입니다.');
                    el.vprice.focus();
                    return;
                }
                if (!vunitpriceVal) {
                    Make_Toast('구매 사유에서 매입단가는 필수항목입니다.');
                    el.vunitprice.focus();
                    return;
                }
            }

            const stockVal = el.stock.val();
            if (!stockVal) {
                Make_Toast('입고량을 입력하세요.');
                el.stock.focus();
                return;
            }

            if (!confirm('입고하시겠습니까?')) return;

            const params = {
                hncode: self.vars.hncode,
                hpcode: self.vars.hpcode,
                typ: 1,
                stock: formatWeightConvert(stockVal, el.stockType.val()),
                reason: reasonVal,
                vcode: self.vars.vcode,
                v_price: vpriceVal,
                v_unitprice: vunitpriceVal,
                in_memo: el.memo.val(),
                indate: el.indate.val()
            };

            const response = await Model.pharm_m.Input_Pharm_Medicine_InOut(params);
            if (response.effect > 0) {
                Make_Toast('입고하였습니다.');
                self.close();
                MainFrame.loadList();
            } else {
                Make_Toast('네트워크 장애로 인해 입고처리에 실패 하였습니다.\n다시시도하여주세요.');
            }
        }
    };
})();

const ProdHerbModal = (() => {
    let el = null;
    let self = null;

    return {
        $el: {},
        vars: {
            hncode: '',
            wvalue: 0,
            mtcode: ''
        },
        init: function() {
            this.$el = {
                wrap: $('#pop_produce_herb'),
                mainTitle: $('#pop_produce_herb #mainTitle'),
                btnClose: $('#pop_produce_herb #Xbtn, #pop_produce_herb #Xbtn2'),
                btnSubmit: $('#pop_produce_herb #btnProdHerb'),

                hnname: $('#p_hnname'),
                mskey: $('#m_skey'),
                mlist: $('#mlist'),
                inputMaterial: $('#p_InputMaterail'),
                mUnitType: $('#p_MUnitType'),

                batchNo: $('#p_batchno'),
                birthDate: $('#birthDate'),
                periodDate: $('#periodDate'),
                outputMedicine: $('#p_OutputMedicine'),

                realPriceBtn: $('#realPrice'),
                defaultPriceBtn: $('#defaultPrice'),
                defaultPriceBtnA: $('#gradea'),
                defaultPriceBtnB: $('#gradeb'),
                defaultPriceBtnC: $('#gradec'),
                defaultPriceBtnD: $('#graded'),
                defaultPriceBtnE: $('#gradee'),
                gPrice: $('#p_gPrice'),
                packagePrice: $('#p_packagePrice'),
                priceA: $('#p_PriceA'),
                priceB: $('#p_PriceB'),
                priceC: $('#p_PriceC'),
                priceD: $('#p_PriceD'),
                priceE: $('#p_PriceE'),

                testFile: $('#test_file'),
                testFileName: $('#test_file_name'),
                testFileClear: $('#test_file_clear'),
                fileNameBoxIcon: $('.pop_produceherb_con .f_name_box i')
            };
            el = this.$el;
            self = this;

            self.bindEvents();
        },

        bindEvents: function() {
            el.btnClose.on('click', function() {
                self.close();
            });

            el.birthDate.add(el.periodDate).on('click', function() {
                if (typeof this.showPicker === 'function') {
                    this.showPicker();
                }
            });

            el.inputMaterial.on('input', function() {
                let val = this.value.replace(/[^0-9.]/g, '').replace(/^\./, '');
                const parts = val.split('.');
                if (parts.length > 2) {
                    val = parts[0] + '.' + parts.slice(1).join('');
                }
                this.value = val;
            });

            el.inputMaterial.on('focusout', function() {
                if ($(this).val().trim() === '') {
                    alert('원재료 투입량을 입력하셔야 합니다.');
                    setTimeout(() => el.inputMaterial.focus(), 10);
                }
            });

            el.mskey.on('focusin', function() { $(this).addClass('active'); });
            el.mskey.on('focusout', function() { $(this).removeClass('active'); });

            el.mskey.on('keypress', async function(e) {
                if (e.which === 13 || e.keyCode === 13) {
                    const skey = $(this).val().trim();
                    if (!skey) {
                        Make_Toast('원재료명을 입력하세요.');
                        el.mskey.focus();
                        return;
                    }
                    const response = await Model.pharm_m.Load_Pharm_Material_All({
                        page: 1,
                        pcnt: 100,
                        skey: skey
                    });
                    self.renderMaterialList(response.list || [], response.total || 0);
                }
            });

            el.mlist.on('click', 'a[data-role="mtname"]', function() {
                const $target = $(this);
                self.vars.mtcode = $target.data('mtcode');
                el.mskey.val($target.text().trim());
                el.mlist.removeClass('active');
                el.inputMaterial.prop('disabled', false).focus();
            });

            $(document).on('click', function(e) {
                if (!$(e.target).closest('#mlist, #m_skey').length) {
                    el.mlist.removeClass('active');
                }
            });

            el.realPriceBtn.on('click', function() {
                el.realPriceBtn.addClass('active');
                el.defaultPriceBtn.removeClass('active');
                self.clearGradePrices();
            });

            el.defaultPriceBtn.on('click', function() {
                const priceVal = $.trim(el.gPrice.val());
                if (priceVal === '') {
                    alert('근당 가격을 입력하세요.');
                    el.gPrice.focus();
                    return;
                }
                el.realPriceBtn.removeClass('active');
                el.defaultPriceBtn.addClass('active');
                self.updateGradePrices(priceVal);
            });

            el.gPrice.on('input', function() {
                this.value = this.value.replace(/[^0-9]/g, '');
                const priceVal = $(this).val();
                const wValue = self.vars.wvalue;

                if (!priceVal || !wValue) {
                    el.packagePrice.text('');
                    return;
                }
                el.packagePrice.text(calculateTotalPriceByWeight(wValue, priceVal));
            });

            el.testFile.on('change', function() {
                const file = this.files[0];
                el.testFileName.text(file ? file.name : '선택된 파일 없음');
                el.fileNameBoxIcon.toggleClass('active', Boolean(file));
                if (file) {
                    el.testFileClear.show();
                }
            });

            el.testFileClear.on('click', function() {
                self.clearTestFile();
                el.testFileClear.hide();
            });

            el.btnSubmit.on('click', function() {
                self.submit();
            });
        },

        open: function(data) {
            stopScroll();
            self.reset();

            self.vars.hncode = $('#hncode').text().trim();
            self.vars.wvalue = data.wvalue || 0;

            el.hnname.html(data.hnname || '');
            el.mainTitle.html('생산하기');
            el.btnSubmit.show();
            el.wrap.show();
        },

        close: function() {
            startScroll();
            self.reset();
            el.wrap.hide();
        },

        reset: function() {
            self.vars = { hncode: '', wvalue: 0, mtcode: '' };

            self.clearTestFile();
            el.testFileClear.hide();

            el.mUnitType.val(1);
            el.mskey.val('');
            el.mlist.empty().removeClass('active');

            el.inputMaterial.val('').prop('disabled', true);
            el.outputMedicine.val('');
            el.batchNo.val('');

            const today = formatDate(new Date());
            el.birthDate.val(today);
            el.periodDate.val(today);

            el.gPrice.val('');
            el.packagePrice.text('');
            self.clearGradePrices();
        },

        clearGradePrices: function() {
            el.priceA.val('');
            el.priceB.val('');
            el.priceC.val('');
            el.priceD.val('');
            el.priceE.val('');
        },

        updateGradePrices: function(priceVal) {
            el.priceA.val(getDiscountPrice(priceVal, el.defaultPriceBtnA.val()));
            el.priceB.val(getDiscountPrice(priceVal, el.defaultPriceBtnB.val()));
            el.priceC.val(getDiscountPrice(priceVal, el.defaultPriceBtnC.val()));
            el.priceD.val(getDiscountPrice(priceVal, el.defaultPriceBtnD.val()));
            el.priceE.val(getDiscountPrice(priceVal, el.defaultPriceBtnE.val()));
        },

        clearTestFile: function() {
            el.testFile.val('');
            if (el.testFile[0]) {
                el.testFile[0].value = '';
            }
            el.testFileName.text('선택된 파일 없음');
            el.fileNameBoxIcon.removeClass('active');
        },

        renderMaterialList: function(list, total) {
            let html = '';
            if (total > 0) {
                html = list.map(item => `
                    <a href="javascript:;" class="data" data-mtcode="${item.mtcode}" data-role="mtname">${item.mtname}</a>
                `).join('');
            } else {
                html = `<a href="javascript:;" class="mname" data-mcode="">등록된 원재료가 없습니다.</a>`;
            }
            el.mlist.addClass('active').html(html);
        },

        submit: async function() {
            const { hncode, mtcode } = self.vars;

            const validations = [
                { val: hncode,                  msg: '생산하실 약재를 선택하세요.',            target: $('#hncode') },
                { val: mtcode,                  msg: '생산에 필요한 원재료를 검색하세요.',      target: el.mskey },
                { val: el.inputMaterial.val(),  msg: '생산에 필요한 원재료 투입량을 입력하세요.', target: el.inputMaterial },
                { val: el.batchNo.val(),        msg: '제조번호를 입력하세요.',                  target: el.batchNo },
                { val: el.birthDate.val(),      msg: '제조일자를 선택하세요.',                  target: el.birthDate },
                { val: el.periodDate.val(),     msg: '유통기한를 선택하세요.',                  target: el.periodDate },
                { val: el.outputMedicine.val(), msg: '생산량을 입력하세요.',                    target: el.outputMedicine },
                { val: el.gPrice.val(),         msg: '근당가격을 입력하세요.',                  target: el.gPrice },
                { val: el.priceA.val(),         msg: '등급A 가격을 입력하세요.',                target: el.priceA },
                { val: el.priceB.val(),         msg: '등급B 가격을 입력하세요.',                target: el.priceB },
                { val: el.priceC.val(),         msg: '등급C 가격을 입력하세요.',                target: el.priceC },
                { val: el.priceD.val(),         msg: '등급D 가격을 입력하세요.',                target: el.priceD },
                { val: el.priceE.val(),         msg: '등급E 가격을 입력하세요.',                target: el.priceE }
            ];

            for (const rule of validations) {
                if (!formValidate(rule.val, rule.msg, rule.target)) return;
            }

            const fileInput = el.testFile[0];
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                Make_Toast('시험성적서 파일을 선택해주세요.');
                return;
            }

            if (!confirm('생산을 진행하시겠습니까?')) return;

            const convertedInputMaterial = formatWeightConvert(el.inputMaterial.val(), el.mUnitType.val());
            const params = {
                hncode: hncode,
                p_batchno: el.batchNo.val(),
                birthDate: el.birthDate.val(),
                periodDate: el.periodDate.val(),
                price: el.packagePrice.text(),
                gPrice: el.gPrice.val(),
                grade_a: el.priceA.val(),
                grade_b: el.priceB.val(),
                grade_c: el.priceC.val(),
                grade_d: el.priceD.val(),
                grade_e: el.priceE.val(),
                test_file: fileInput.files[0]
            };

            const response = await Model.pharm_m.Insert_Pharm_Medicine_Product(params);
            if (response.effect > 0) {
                const hpcode = response.hpcode;

                await Model.pharm_m.Input_Pharm_Medicine_InOut({
                    hncode: hncode,
                    hpcode: hpcode,
                    typ: 1,
                    stock: el.outputMedicine.val(),
                    reason: 2,
                    in_memo: '약재생산입고',
                    indate: fnToDay(true)
                });

                await Model.pharm_m.Input_Pharm_Material_InOut({
                    mtcode: mtcode,
                    typ: 2,
                    stock: convertedInputMaterial,
                    reason: 2,
                    in_memo: '약재생산출고||' + hpcode,
                    indate: fnToDay(true)
                });

                Make_Toast('생산을 등록하였습니다.');
                self.close();

                MainFrame.loadList({ resetPage: true });
            } else {
                Make_Toast('생산 등록에 실패하였습니다.');
            }
        }
    };
})();

const OutStockModal = (() => {
    let el = null;
    let self = null;

    return {
        $el: {},
        vars: {
            hncode: '',
            hpcode: '',
            wvalue: 0,
            vcode: ''
        },
        init: function() {
            this.$el = {
                wrap: $('#pop_outMedicine'),
                btnClose: $('#OutXbtn, #OutXbtn2'),
                btnSubmit: $('#btnOutStockDo'),
                hnname: $('#out_hnname'),
                prdcode: $('#out_prdcode'),
                reason: $('#out_reason'),
                unitWeight: $('#outunitWeight'),
                stock: $('#out_stock'),
                vendors: $('#vendor4, #vendor6, #vendor5'),
                vkey: $('#vo_skey'),
                vlist: $('#vo_list'),
                noDataTag: $('#noptag2'),
                vunitprice: $('#vo_unitprice'),
                vprice: $('#vo_price'),
                indate: $('#out_indate'),
                memo: $('#out_memo')
            };
            el = this.$el;
            self = this;

            self.bindEvents();
        },

        bindEvents: function() {
            el.btnClose.on('click', function() {
                self.close();
            });

            el.indate.on('click', function() {
                if (typeof this.showPicker === 'function') {
                    this.showPicker();
                }
            });

            el.reason.on('change', function() {
                if ($(this).val() === '1') {
                    el.vendors.css('display', 'flex');
                    el.vkey.focus();
                } else {
                    el.vendors.hide();
                    self.resetVendor();
                }
            });

            el.vunitprice.on('input', function() {
                if (typeof self.calcTotalPrice === 'function') {
                    self.calcTotalPrice();
                }
            });

            el.vkey.on('keypress', async function(e) {
                if (e.which === 13 || e.keyCode === 13) {
                    const skey = $(this).val().trim();
                    if (!skey) {
                        Make_Toast('업체명을 입력하세요.');
                        return;
                    }
                    const response = await Model.pharm_m.Load_Pharm_VendorForSearch({ skey });
                    self.renderVendorList(response.list || []);
                }
            });

            el.vlist.on('click', '.btnVendor2', function() {
                const $target = $(this);
                self.vars.vcode = $target.data('vcode');
                el.vkey.val($target.text().trim()).removeClass('active');
                el.vlist.removeClass('active').empty();
            });

            $(document).on('click', function(e) {
                if (!$(e.target).closest('#so_list').length) {
                    el.vlist.removeClass('active');
                }
            });

            el.btnSubmit.on('click', function() {
                self.submit();
            });
        },

        open: function(data) {
            stopScroll();
            self.reset();

            self.vars.hncode = data.hncode || '';
            self.vars.hpcode = data.hpcode || '';
            el.hnname.html(data.hnname || '');
            el.unitWeight.html(data.wname || '');
            el.prdcode.html(self.vars.hpcode);

            el.reason.html(Medicine_OutStock_Reason_Html());
            el.wrap.show();
        },

        close: function() {
            startScroll();
            self.reset();
            el.wrap.hide();
        },

        reset: function() {
            self.vars = { hncode: '', hpcode: '', wvalue: 0, vcode: '' };

            el.hnname.text('');
            el.prdcode.text('');
            el.unitWeight.text('-');
            el.reason.val('');
            el.stock.val('');
            el.memo.val('');
            el.indate.val(formatDate(new Date()));

            el.vendors.hide();
            self.resetVendor();
        },

        resetVendor: function() {
            self.vars.vcode = '';
            el.vlist.empty().removeClass('active');
            el.vkey.val('').removeClass('active');
            el.noDataTag.hide();
            el.vunitprice.val('');
            el.vprice.val('');
        },

        renderVendorList: function(list) {
            if (list.length > 0) {
                const html = list.map(item => `
                    <div class="v_box">
                        <a href="javascript:void(0);" class="data btnVendor2" data-vcode="${item.ve_code}">${item.ve_name}</a>
                    </div>
                `).join('');
                el.vkey.addClass('active');
                el.vlist.addClass('active').html(html);
                el.noDataTag.hide();
            } else {
                el.vkey.removeClass('active');
                el.vlist.removeClass('active').empty();
                el.noDataTag.show();
            }
        },

        submit: async function() {
            if (!self.vars.hncode || !self.vars.hpcode) {
                Make_Toast('약재정보를 확인하세요.');
                return;
            }

            const outReason = el.reason.val();
            if (!outReason) {
                Make_Toast('출고사유를 선택하세요.');
                el.reason.focus();
                return;
            }

            const stockVal = el.stock.val().trim();
            if (!stockVal || Number(stockVal) <= 0) {
                Make_Toast('출고 수량을 입력하세요.');
                el.stock.focus();
                return;
            }

            const vpriceVal = el.vprice.val().trim();
            const vunitpriceVal = el.vunitprice.val().trim();

            if (outReason === '1') {
                if (!self.vars.vcode) {
                    Make_Toast('판매업체 검색 후 업체를 선택해주세요.');
                    el.vkey.focus();
                    return;
                }
                if (!vunitpriceVal) {
                    Make_Toast('판매 단가를 입력하세요.');
                    el.vunitprice.focus();
                    return;
                }
                if (!vpriceVal) {
                    Make_Toast('판매 총액을 입력하세요.');
                    el.vprice.focus();
                    return;
                }
            }

            if (!confirm('출고 하시겠습니까?')) return;

            const params = {
                hncode: self.vars.hncode,
                hpcode: self.vars.hpcode,
                typ: 2,
                stock: stockVal,
                reason: outReason,
                vcode: self.vars.vcode,
                v_price: vpriceVal,
                v_unitprice: vunitpriceVal,
                in_memo: el.memo.val(),
                indate: el.indate.val()
            };

            const response = await Model.pharm_m.Input_Pharm_Medicine_InOut(params);
            if (response.effect > 0) {
                Make_Toast('출고 처리되었습니다.');
                self.close();
                MainFrame.loadList();
            } else {
                Make_Toast('네트워크 장애로 인해 출고처리에 실패하였습니다.\n다시 시도해주세요.');
            }
        }
    };
})();

const PriceEditModal = (() => {
    let el = null;
    let self = null;

    return {
        $el: {},
        vars: {
            hpcode: '',
            hncode : '',
            wvalue: 0,
            defaultPriceA: 0,
            defaultPriceB: 0,
            defaultPriceC: 0,
            defaultPriceD: 0,
            defaultPriceE: 0,
        },
        init: function() {
            this.$el = {
                form: $('#EditProdHerbWrap'),
                btnEditHerb : $('#btnEditHerb'),
                m_gPrice: $('#m_gPrice'),
                m_packagePrice: $('#m_packagePrice'),
                btnClose: $('#EditXbtn, #EditXbtn2'),
                realPrice: $('#m_realPrice'),
                defaultPrice: $('#m_defaultPrice'),
                priceA: $('#m_PriceA'),
                priceB: $('#m_PriceB'),
                priceC: $('#m_PriceC'),
                priceD: $('#m_PriceD'),
                priceE: $('#m_PriceE')
            };
            el = this.$el;
            self = this;

            self.bindEvents();
        },

        bindEvents: function() {
            el.btnClose.on('click', function() {
                self.close();
            });

            el.realPrice.on('click', function() {
                el.priceA.val('');
                el.priceB.val('');
                el.priceC.val('');
                el.priceD.val('');
                el.priceE.val('');

                el.realPrice.addClass('active');
                el.defaultPrice.removeClass('active');
            });

            el.defaultPrice.on('click', function() {
                const priceVal = $.trim(el.m_gPrice.val());
                if (!priceVal) {
                    Make_Toast('근당 가격을 입력하세요.');
                    el.m_gPrice.focus();
                    return;
                }
                self.calcGradePrices(priceVal);

                el.realPrice.removeClass('active');
                el.defaultPrice.addClass('active');
            });

            el.m_gPrice.on('input', function() {
                this.value = this.value.replace(/[^0-9]/g, '');
                const priceVal = $(this).val();
                const wValue = self.vars.wvalue;

                if (!priceVal || !wValue) {
                    el.m_packagePrice.text('');
                    return;
                }
                el.m_packagePrice.text(calculateTotalPriceByWeight(wValue, priceVal));

                if (el.defaultPrice.hasClass('active')) {
                    self.calcGradePrices(priceVal);
                }
            });

            el.btnEditHerb.on('click',function(){
                console.log('dddd');
                self.submit();
            });

        },

        open: async function(data) {
            self.reset();

            self.vars.hpcode = data.hpcode || '';
            self.vars.hncode = data.hncode || '';
            self.vars.wvalue = data.wvalue || 0;
            self.vars.defaultPriceA = data.priceA || 0;
            self.vars.defaultPriceB = data.priceB || 0;
            self.vars.defaultPriceC = data.priceC || 0;
            self.vars.defaultPriceD = data.priceD || 0;
            self.vars.defaultPriceE = data.priceE || 0;

            self.loadList(data.hpcode);
            el.form.show();
        },

        loadList: async function(hpcode) {
            const params = { hpcode: hpcode };
            const response = await Model.pharm_m.Load_Pharm_Medicine_Product_Price(params);
            self.setData(response);
        },

        setData: function(response) {
            const items = response.list || [];
            const tcnt = response.total || 0;

            if (tcnt === 0 || items.length === 0) {
                Make_Toast('가격정보가 없습니다.');
                self.close();
                return;
            }

            const data = items[0];
            el.m_gPrice.val(data.price);
            el.m_packagePrice.text(calculateTotalPriceByWeight(self.vars.wvalue, data.price));

            el.priceA.val(data.grade_a);
            el.priceB.val(data.grade_b);
            el.priceC.val(data.grade_c);
            el.priceD.val(data.grade_d);
            el.priceE.val(data.grade_e);
        },

        close: function() {
            self.reset();
            el.form.hide();
        },

        reset: function() {
            el.m_gPrice.val('');
            el.m_packagePrice.text('');
            el.priceA.val('');
            el.priceB.val('');
            el.priceC.val('');
            el.priceD.val('');
            el.priceE.val('');
            el.realPrice.removeClass('active');
            el.defaultPrice.removeClass('active');
        },

        calcGradePrices: function(priceVal) {
            el.priceA.val(getDiscountPrice(priceVal, self.vars.defaultPriceA));
            el.priceB.val(getDiscountPrice(priceVal, self.vars.defaultPriceB));
            el.priceC.val(getDiscountPrice(priceVal, self.vars.defaultPriceC));
            el.priceD.val(getDiscountPrice(priceVal, self.vars.defaultPriceD));
            el.priceE.val(getDiscountPrice(priceVal, self.vars.defaultPriceE));
        },
        submit : async function(){
            const validations = [
                { val: self.vars.hpcode,      msg: '잘못된 접근입니다.'},
                { val: self.vars.hncode,      msg: '잘못된 접근입니다.'},
                { val: el.m_gPrice.val(),         msg: '근당가격을 입력하세요.',                  target: el.gPrice },
                { val: el.priceA.val(),         msg: '등급A 가격을 입력하세요.',                target: el.priceA },
                { val: el.priceB.val(),         msg: '등급B 가격을 입력하세요.',                target: el.priceB },
                { val: el.priceC.val(),         msg: '등급C 가격을 입력하세요.',                target: el.priceC },
                { val: el.priceD.val(),         msg: '등급D 가격을 입력하세요.',                target: el.priceD },
                { val: el.priceE.val(),         msg: '등급E 가격을 입력하세요.',                target: el.priceE }
            ];

            for (const rule of validations) {
                if (!formValidate(rule.val, rule.msg, rule.target)) return;
            }

            if(window.confirm('수정하시겠습니까?')==true) {
                const params = {
                    hpcode: self.vars.hpcode,
                    hncode: self.vars.hncode,
                    price: el.m_gPrice.val(),
                    priceA: el.priceA.val(),
                    priceB: el.priceB.val(),
                    priceC: el.priceC.val(),
                    priceD: el.priceD.val(),
                    priceE: el.priceE.val(),
                };
                let response = await Model.pharm_m.Insert_Pharm_Medicine_Price(params);
                let effect = response.effect;
                if (effect > 0) {
                    Make_Toast('수정하였습니다.');
                    self.close();
                }
            }
        }
    };
})();

const ExamViewer = {
    open: async function(hpcode) {
        if (!hpcode) {
            Make_Toast('제품 코드가 올바르지 않습니다.');
            return;
        }

        const width = 850;
        const height = 900;
        const left = Math.round((window.screen.width - width) / 2);
        const top = Math.round((window.screen.height - height) / 2);

        const popWin = window.open(
            '',
            'examViewerPopup',
            `width=${width},height=${height},top=${top},left=${left},scrollbars=yes,resizable=yes`
        );

        if (!popWin) {
            Make_Toast('팝업이 차단되었습니다. 팝업 허용을 활성화해주세요.');
            return;
        }

        popWin.document.write(`
            <html>
            <head><title>시험성적서 확인</title></head>
            <body style="display:flex;justify-content:center;align-items:center;height:100vh;margin:0;font-family:sans-serif;color:#666;">
                <h3>파일을 불러오는 중입니다...</h3>
            </body>
            </html>
        `);

        try {
            const response = await fetch('/Api/View_Pharm_Image', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    params: { cd: hpcode }
                })
            });

            const contentType = response.headers.get('Content-Type') || '';
            if (!response.ok || contentType.includes('application/json')) {
                let errorMsg = '시험성적서 파일을 찾을 수 없습니다.';
                try {
                    const errData = await response.json();
                    errorMsg = errData.messages?.error || errData.message || errorMsg;
                } catch (e) {
                    const textData = await response.text();
                    if (textData) errorMsg = textData;
                }
                throw new Error(errorMsg);
            }

            const blob = await response.blob();
            const blobUrl = URL.createObjectURL(blob);

            popWin.document.open();

            if (contentType.includes('pdf')) {
                popWin.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>시험성적서 (PDF)</title>
                        <style>html, body { margin:0; padding:0; width:100%; height:100%; overflow:hidden; }</style>
                    </head>
                    <body>
                        <iframe src="${blobUrl}" style="width:100%; height:100%; border:none;"></iframe>
                    </body>
                    </html>
                `);
            } else {
                popWin.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>시험성적서 확인</title>
                        <style>
                            body {
                                margin: 0;
                                padding: 20px;
                                background-color: #f5f5f5;
                                display: flex;
                                justify-content: center;
                                align-items: flex-start;
                                -webkit-user-select: none;
                                user-select: none;
                            }
                            .img-box {
                                position: relative;
                                display: inline-block;
                                box-shadow: 0 4px 10px rgba(0,0,0,0.15);
                                background: #fff;
                            }
                            img {
                                max-width: 100%;
                                height: auto;
                                display: block;
                                pointer-events: none;
                            }
                            .overlay {
                                position: absolute;
                                top: 0;
                                left: 0;
                                width: 100%;
                                height: 100%;
                                background: transparent;
                            }
                        </style>
                    </head>
                    <body oncontextmenu="return false;" ondragstart="return false;">
                        <div class="img-box">
                            <img src="${blobUrl}" alt="시험성적서">
                            <div class="overlay"></div>
                        </div>
                    </body>
                    </html>
                `);
            }

            popWin.document.close();

            $(popWin).on('unload', () => {
                URL.revokeObjectURL(blobUrl);
            });
        } catch (err) {
            console.error('에러 발생:', err.message);
            if (popWin && !popWin.closed) {
                popWin.close();
            }
            Make_Toast(err.message);
        }
    }
};