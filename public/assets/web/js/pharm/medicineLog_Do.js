$(document).ready(function(){
    MainFrame.init();
    MainFrame.loadList();
});

const MainFrame = {
    $el : {},
    init : function(){
        this.$el = {
            list : $('#dataList'),
            prdcode : $('#prdcode'),
            pageArea : $('#pageArea'),
            sdate : $('#sdate'),
            edate : $('#edate'),
            stype : $('#searchType'),
            period : $('.period'),
            btnsearch : $('#btnSearch'),
            btnLocation : $('#btnLocation')
        };

        this.bindEvents();
    },

    bindEvents : function(){
        const { period, sdate, edate, btnLocation, btnsearch } = this.$el;

        DateUtil.bindPeriodButtons({
            $buttons: period,
            $sdate: sdate,
            $edate: edate,
            onSelect: () => this.loadList()
        });

        btnLocation.on('click', function(){
            const hncode = $(this).data('hncode');
            Nav.move('/prodList', { cd: hncode }, { requireAuth: true });
        });

        btnsearch.on('click', () => {
            this.reset();
            this.loadList();
        });
    },

    reset : function(){
        this.$el.pageArea.data('page', 1);
    },

    getParams: function() {
        const { pageArea, sdate, edate, prdcode, stype } = this.$el;

        return {
            page : pageArea.data('page') || 1,
            pcnt : pageArea.data('pcnt') || 10,
            sdate : sdate.val(),
            edate : edate.val(),
            prdcode : prdcode.text(),
            skey : stype.val()
        };
    },

    loadList: async function() {
        const params = this.getParams();
        const response = await Model.pharm_m.Load_Pharm_MedicineLog(params);
        console.log(response);
        this.render(response);
    },

    render: function(response){
        const { list, pageArea } = this.$el;
        const items = response.list || [];
        const tcnt = response.total || 0;
        let html = '';

        if (tcnt > 0) {
            $.each(items, function (index, el) {
                let strstock = (el.m_input > 0) ? '입고' : '출고';
                let stock = (el.m_input > 0) ? el.m_input : el.m_output;
                html += `
                <tr>
                    <td>${el.indate}</td>
                    <td>${strstock}</td>
                    <td>${stock}개</td>
                    <td>${Material_InStock_Reason(el.reason)}</td>
                    <td>${el.memo}</td>
                </tr>
                `;
            });
        } else {
            html = `<tr><td colspan="5">등록된 입출고 로그가 없습니다.</td></tr>`;
        }

        list.html(html);

        const options = {
            page: pageArea.data('page'),
            total: tcnt,
            perpage: pageArea.data('pcnt'),
            bname: 'btnLinkPaging'
        };
        pageArea.html(Make_Page_Html('simple', options));
    }
};