@extends('web.template.layout_mypage_phar')
@section('content')


<script src="<?=URL_PHARM_ASSETS?>/prodList_Do.js?rnd=<?echo(rand()); ?>"> </script>
<section class="merright">
    <div class="common_list_wrap plp_wrap">
        <input type="hidden" id="gradea" value="<?=$body['grade']['grade_a'];?>" />
        <input type="hidden" id="gradeb" value="<?=$body['grade']['grade_b'];?>" />
        <input type="hidden" id="gradec" value="<?=$body['grade']['grade_c'];?>" />
        <input type="hidden" id="graded" value="<?=$body['grade']['grade_d'];?>" />
        <input type="hidden" id="gradee" value="<?=$body['grade']['grade_e'];?>" />

        <p class="main_title mb10">생산 내역</p>

        <div class="area area1 mb10 flexType3">
            <div class="left">
                <div class="data_box flexType2">
                    <p class="cat">약재코드</p>
                    <p class="h_code" id="hncode"><?=$body['hncode'];?></p>
                </div>
                <div class="data_box flexType2">
                    <p class="cat cat2">약재명</p>
                    <p class="h_name" id="hnname" data-hnname="<?=$body['hnname'];?>"><?=$body['hnname'];?></p>
                </div>
            </div>
            <div class="right">
                <button type="button" id="" name="" class="btnType32-2 mr10" onclick="go_herbList()" >목록으로</button>
                <button type="button" id="prod_herb" name="prod_herb" class="btnType32-1" data-hnname="<?=$body['hnname'];?>" data-wvalue="<?=$body['wvalue'];?>" data-wname="<?=$body['wname'];?>">생산하기</button>

            </div>
        </div>
        <div class="area area3">

            <?php $body?>
        </div>

        {{-- 목록 + 페이징: App\Livewire\Pharm\ProdList --}}
        <livewire:pharm.prod-list :hncode="$body['hncode']" :per-page="$body['pcnt']" />

    </div>

</section>

@include('web.include.pop_InMedicine_View')
@include('web.include.pop_OutMedicine_View')
@include('web.include.pop_ProduceHerb_View')
@include('web.include.pop_EditProdHerb_View')

@endsection
