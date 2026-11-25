@extends('web.template.layout_mypage_dj')
@section('content')
    <script src="<?=URL_MASTER_ASSETS?>/herbListMaster_Do.js?rnd=<?= rand(); ?>"></script>

    <script>
    </script>
<section class="merright">
<form id="thisForm" method="post" onsubmit="return false">
    <input type="hidden" name="" value="$hncode">
    <div class="herb_list_master filter_box flexType6">
        <div class="merli1-1-1">
            <select name="" id="" class="filter filter1 mr10">
                <option value="">상태</option>
                <option value="">승인</option>
                <option value="">미승인</option>
                <option value="">반려</option>
            </select>
            <!--                    <button type="button" class="itemFilter" id="showAll" name="showAll">전체보기</button>-->
            <!--                    <button type="button" class="itemFilter" id="approved" name="approved">승인</button>-->
            <!--                    <button type="button" class="itemFilter" id="notApproved" name="notApproved">미승인</button>-->
            <!--                    <button type="button" class="itemFilter" id="rejected" name="rejected">반려</button>-->
            <select name="" id="pharli" class="filter filter2 mr10">
                <option value="">제약사</option>
                <option value="광명당">광명당</option>
                <option value="대연제약">대연제약</option>
                <option value="디제이허브">디제이허브</option>
                <option value="바른한방">바른한방</option>
                <option value="영천">영천</option>
                <option value="CJ">CJ</option>
                <option value="CK">CK</option>
                <option value="허브팜">허브팜</option>
            </select>
            <select name="" id="" class="filter filter3">
                <option value="">이벤트 영역</option>
                <option value="">인기 한약재</option>
                <option value="">추천 한약재</option>
                <option value="">정기 구독</option>
            </select>
        </div>
    </div>
    {{-- 검색 + 목록 + 더보기: App\Livewire\Master\HerbList --}}
    <livewire:master.herb-list />
</form>
</section>
@include('web.include.pop_Event_View')
@include('web.include.pop_ThumMaster_View')
@include('web.include.pop_RejectMaster_View')
@endsection