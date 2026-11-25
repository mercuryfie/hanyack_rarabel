@extends('web.template.layout_board')
@section('content')



<section class="content">
    <div class="noticeBox">
        <div class="titleBox">
            <p class="title">공지사항</p>
            <p class="msg">새로운 소식과 유용한 정보를 한 곳에서 확인하세요.</p>
        </div>
        <table class="noticeTable">
            <thead>
            <tr>
                <td class="type">제목</td>
                <td class="text">[notice] bank and card service on the construction</td>
            </tr>
            </thead>
            <tabody>
                <tr>
                    <td class="type">작성자</td>
                    <td class="text">djmedi</td>
                </tr>
                <tr>
                    <td class="type">작성일</td>
                    <td class="text">2025.01.01</td>
                </tr>
            </tabody>
        </table>
        <div class="noticeContents">
            <p>hello</p>
        </div>
        <div class="inq_last_box not_last_box">
            <button type="button" class="btnType99" onclick="go_Board_Notice_Form();">수정</button>
            <button type="button" class="btnType9" onclick="">삭제</button>
        </div>
    </div>
</section>

@endsection
