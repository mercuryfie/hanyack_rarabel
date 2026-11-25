<?php

use App\Http\Controllers\Api\ApiCommonController;
use App\Http\Controllers\Api\ApiShopController;
use App\Http\Controllers\MainController;
use App\Http\Controllers\MemberController;
use Illuminate\Support\Facades\Route;

/*
 | Ported from CI4 app/Config/Routes.php. URLs are kept identical (including casing)
 | because the existing JS calls them by path.
 |
 | CI4 `$routes->match(['GET','POST'], ...)` -> Route::match(['get','post'], ...)
 | Role checks: CI4 Check_Auth([...]) in the constructor -> ->middleware('role:pharm,decoc')
 |
 | Duplicate URLs: CI4 kept the FIRST registration of a path, Laravel keeps the LAST.
 | When porting, register each path once, with the controller CI4 actually used:
 |   Api/Load_Herb_Info -> ApiCommonController (NOT ApiController::Load_Herb_Info)
 |
 | Screens (Mypharm/*, Mydecoc/*, Mypage/*, Board/*, Product/*, Order/Cart, pop/popMaching) are at the
 | bottom; their CI4 Check_Auth roles are enforced by the role middleware.
 */

Route::get('/', [MainController::class, 'Main']);
Route::get('/intro', [MemberController::class, 'Login']);

/* Login */
Route::get('Member/Login', [MemberController::class, 'Login']);
Route::get('Member/Join', [MemberController::class, 'Join']);
Route::match(['get', 'post'], 'Member/Login_Do', [MemberController::class, 'Login_Do']);
Route::get('Member/Logout', [MemberController::class, 'LogOut']);

/* API - common (no role check in CI4; ListAll/ListByMain are public) */
Route::match(['get', 'post'], 'Api/Load_Herb_ListAll', [ApiCommonController::class, 'Load_Herb_ListAll']);
Route::match(['get', 'post'], 'Api/Load_Herb_ListByMain', [ApiCommonController::class, 'Load_Herb_ListByMain']);
Route::match(['get', 'post'], 'Api/Load_Herb_Info', [ApiCommonController::class, 'Load_Herb_Info']);
Route::match(['get', 'post'], 'Api/Load_Medicine_Option1', [ApiCommonController::class, 'Load_Medicine_Option1']);

/* API - decoc (role check is inside each action, as in CI4: master|decoc -> else Error002) */
Route::controller(\App\Http\Controllers\Api\ApiDecocController::class)->group(function () {
    Route::match(['get', 'post'], 'Api/Load_Medicine_decoc', 'Load_Medicine_decoc');
    Route::match(['get', 'post'], 'Api/Load_Medicine_Decoc_Match', 'Load_Medicine_Decoc_Match');
    Route::match(['get', 'post'], 'Api/Update_Medicine_Decoc_Match', 'Update_Medicine_Decoc_Match');
    Route::match(['get', 'post'], 'Api/Load_Decoc_Match_Product', 'Load_Decoc_Match_Product');
    Route::match(['get', 'post'], 'Api/Update_Decoc_Info', 'Update_Decoc_Info');
    Route::match(['get', 'post'], 'Api/Add_Decoc_Cart', 'Add_Decoc_Cart');
    Route::match(['get', 'post'], 'Api/Load_Decoc_Cart', 'Load_Decoc_Cart');
    Route::match(['get', 'post'], 'Api/Del_Decoc_Cart', 'Del_Decoc_Cart');
    Route::match(['get', 'post'], 'Api/Add_Decoc_OrderByCart', 'Add_Decoc_OrderByCart');
    Route::match(['get', 'post'], 'Api/Add_Decoc_OrderByList', 'Add_Decoc_SingleOrder');
    Route::match(['get', 'post'], 'Api/Load_Decoc_OrderList', 'Load_Decoc_OrderList');
    Route::match(['get', 'post'], 'Api/Delete_Decoc_Order', 'Delete_Decoc_Order');
    Route::match(['get', 'post'], 'Api/Process_Herb_Like', 'Process_Herb_Like');
});

/* API - pharm (CI4 constructor Check_Auth([master, pharm, decoc]); each action re-checks its own roles) */
Route::controller(\App\Http\Controllers\Api\ApiPharmController::class)->middleware('role:master,pharm,decoc')->group(function () {
    Route::match(['get', 'post'], 'Api/Search_Medicine_Pharm', 'Search_Medicine_Pharm');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Order', 'Load_Pharm_Order');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Medicine_All', 'Load_Pharm_Medicine_All');
    Route::match(['get', 'post'], 'Api/Update_Pharm_OrderByStep', 'Update_Pharm_OrderByStep');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Package', 'Load_Pharm_Package');
    Route::match(['get', 'post'], 'Api/Load_Pharm_PackageDetail', 'Load_Pharm_PackageDetail');
    Route::match(['get', 'post'], 'Api/Update_Pharm_Delivery_Info', 'Update_Pharm_Delivery_Info');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Vendor_All', 'Load_Pharm_Vendor_All');
    Route::match(['get', 'post'], 'Api/Insert_Pharm_Vendor', 'Insert_Pharm_Vendor');
    Route::match(['get', 'post'], 'Api/Update_Pharm_Vendor', 'Update_Pharm_Vendor');
    Route::match(['get', 'post'], 'Api/Delete_Pharm_Vendor', 'Delete_Pharm_Vendor');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Material_All', 'Load_Pharm_Material_All');
    Route::match(['get', 'post'], 'Api/Insert_Pharm_Material', 'Insert_Pharm_Material');
    Route::match(['get', 'post'], 'Api/Update_Pharm_Material', 'Update_Pharm_Material');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Material_Log', 'Load_Pharm_Material_Log');
    Route::match(['get', 'post'], 'Api/Delete_Pharm_Material', 'Delete_Pharm_Material');
    Route::match(['get', 'post'], 'Api/Load_Pharm_VendorForSearch', 'Load_Pharm_VendorForSearch');
    // CI4 typo: points at Input_Psharm_Material_InOut (missing method -> 404). Kept 1:1, MIGRATION §6-13.
    Route::match(['get', 'post'], 'Api/Input_Pharm_Material_InOut', 'Input_Psharm_Material_InOut');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Material_TradeList', 'Load_Pharm_Material_TradeList');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Medicine_SearchByMdcode', 'Load_Pharm_Medicine_SearchByMdcode');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Medicine_Product', 'Load_Pharm_Medicine_Product');
    Route::match(['get', 'post'], 'Api/Input_Pharm_Medicine_InOut', 'Input_Pharm_Medicine_InOut');
    Route::match(['get', 'post'], 'Api/Load_Pharm_MedicineLog', 'Load_Pharm_MedicineLog');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Medicine_TradeList', 'Load_Pharm_Medicine_TradeList');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Medicine_GPrice', 'Load_Pharm_Medicine_GPrice');
    Route::match(['get', 'post'], 'Api/Insert_Pharm_Medicine_GPrice', 'Insert_Pharm_Medicine_GPrice');
    Route::match(['get', 'post'], 'Api/Insert_Pharm_Medicine_Product', 'Insert_Pharm_Medicine_Product');
    Route::match(['get', 'post'], 'Api/View_Pharm_Image', 'View_Pharm_Image');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Medicine_Product_Price', 'Load_Pharm_Medicine_Product_Price');
    Route::match(['get', 'post'], 'Api/Insert_Pharm_Medicine_Price', 'Insert_Pharm_Medicine_Price');
    Route::match(['get', 'post'], 'Api/Load_Pharm_Medicine_Info', 'Load_Pharm_Medicine_Info');
});

/* API - djmedi stock sync (cron, ?tk= token; CI4 Check_Auth commented out -> no role middleware, CSRF exempt) */
Route::controller(\App\Http\Controllers\Api\ApiDjmediController::class)->group(function () {
    Route::match(['get', 'post'], 'Api/syncMedicineData', 'syncMedicineData');
    Route::match(['get', 'post'], 'Api/syncMedicineWeek', 'syncMedicineWeek');
    Route::match(['get', 'post'], 'Api/syncMedicineMonth', 'syncMedicineMonth');
});

/*
 | API - ApiController (old-style POST fields, login + inline role check per action).
 | Api/Load_Herb_Info is NOT here (ApiCommonController, registered first in CI4).
 */
// CI4 routes whose method does not exist in ApiController -> 404 there too (MIGRATION §6-22)
foreach (['Cancel_Order', 'Load_herbList', 'Update_Delicode', 'Order_Step_Do', 'Load_Cart_Count', 'Load_DecocHerbList', 'Update_Edited_RContent'] as $missing) {
    Route::match(['get', 'post'], "Api/{$missing}", [\App\Http\Controllers\Api\ApiController::class, 'notFound']);
}
Route::controller(\App\Http\Controllers\Api\ApiController::class)->middleware('role:master,pharm,decoc')->group(function () {
    // B: claims / return / like
    Route::match(['get', 'post'], 'Api/Load_Claim_Info', 'Load_Claim_Info');
    Route::match(['get', 'post'], 'Api/Return_Do', 'Return_Do');
    Route::match(['get', 'post'], 'Api/Like_Do', 'Like_Do');

    // C: cart / bulk order / order list / delivery addresses
    Route::match(['get', 'post'], 'Api/Insert_Cart', 'Insert_Cart');
    Route::match(['get', 'post'], 'Api/Insert_BigOrder', 'Insert_BigOrder');
    Route::match(['get', 'post'], 'Api/Load_OrderList', 'Load_OrderList');
    Route::match(['get', 'post'], 'Api/Load_orderList', 'Load_OrderList'); // CI4: same method (PHP names are case-insensitive)
    Route::match(['get', 'post'], 'Api/Load_DelInfo', 'Load_DelInfo');
    Route::match(['get', 'post'], 'Api/Insert_DeliInfo', 'Insert_DeliInfo');
    Route::match(['get', 'post'], 'Api/Update_DeliInfo', 'Update_DeliInfo');
    Route::match(['get', 'post'], 'Api/Delete_DeliInfo', 'Delete_DeliInfo');

    // D: shipping / packages / decoc stock (djmedi API)
    Route::match(['get', 'post'], 'Api/Load_Order_Pharm', 'Load_Order_Pharm');
    Route::match(['get', 'post'], 'Api/Ship_Step', 'Ship_Step');
    Route::match(['get', 'post'], 'Api/Load_Package_Decoc', 'Load_Package_Decoc');
    Route::match(['get', 'post'], 'Api/Load_Package_Decoc_List', 'Load_Package_Decoc_List');
    Route::match(['get', 'post'], 'Api/Insert_Package_Deli_Data', 'Insert_Package_Deli_Data');
    Route::match(['get', 'post'], 'Api/Incoming_Do', 'Incoming_Do');
    Route::match(['get', 'post'], 'Api/Load_DecocTotalStock', 'Load_DecocTotalStock');

    // E: product <-> decoc medicine matching
    Route::match(['get', 'post'], 'Api/Load_OrginHerb', 'Load_OrginHerb');
    Route::match(['get', 'post'], 'Api/Load_Match_Data', 'Load_Match_Data');
    Route::match(['get', 'post'], 'Api/Match_Proc', 'Match_Proc');
    Route::match(['get', 'post'], 'Api/Load_herb_Decoc', 'Load_herb_Decoc');
    Route::match(['get', 'post'], 'Api/Load_Decoc_Herb_List', 'Load_Decoc_Herb_List');
    Route::match(['get', 'post'], 'Api/Load_Decoc_Match_Info', 'Load_Decoc_Match_Info');
    Route::match(['get', 'post'], 'Api/Load_Decoc_Match_Info2', 'Load_Decoc_Match_Info2');
    Route::match(['get', 'post'], 'Api/Insert_Match_Data', 'Insert_Match_Data');
    Route::match(['get', 'post'], 'Api/Insert_Match_Data2', 'Insert_Match_Data2');
    Route::match(['get', 'post'], 'Api/Del_Match_Data', 'Del_Match_Data');
    Route::match(['get', 'post'], 'Api/Del_Match_Data2', 'Del_Match_Data2');

    // F: product info / approval / sale / events / uploads
    Route::match(['get', 'post'], 'Api/Load_Product_Info', 'Load_Product_Info');
    Route::match(['get', 'post'], 'Api/Load_Medicine2', 'Load_Medicine2');
    Route::match(['get', 'post'], 'Api/Update_Product_isOk', 'Update_Product_IsOk'); // CI4: same method (case-insensitive)
    Route::match(['get', 'post'], 'Api/Update_Product_IsOk', 'Update_Product_IsOk');
    Route::match(['get', 'post'], 'Api/Update_Product_Reject', 'Update_Product_Reject');
    Route::match(['get', 'post'], 'Api/Re_Approval', 'Re_Approval');
    Route::match(['get', 'post'], 'Api/Update_Product_isSale', 'Update_Product_isSale');
    Route::match(['get', 'post'], 'Api/Load_ProductEvent', 'Load_ProductEvent');
    Route::match(['get', 'post'], 'Api/Insert_Product_Event', 'Insert_Product_Event');
    Route::match(['get', 'post'], 'Api/Upload_file', 'Upload_file');
    Route::match(['get', 'post'], 'Api/Upload_file_editor', 'Upload_file_editor');

    // G: smart order lists
    Route::match(['get', 'post'], 'Api/Load_SmartOrderHerb', 'Load_SmartOrderHerb');
    Route::match(['get', 'post'], 'Api/Load_PharmHerbList', 'Load_PharmHerbList');
    Route::match(['get', 'post'], 'Api/Load_Sale_Herb', 'Load_Sale_Herb');

    // A: board (BoardRepository = CI4 Board_m)
    Route::match(['get', 'post'], 'Api/Load_Board_List', 'Load_Board_List');
    Route::match(['get', 'post'], 'Api/Upload_Board_AttachedImg', 'Upload_Board_AttachedImg');
    Route::match(['get', 'post'], 'Api/Upload_Board_Attachment', 'Upload_Board_Attachment');
    Route::match(['get', 'post'], 'Api/Update_Board_Attachment', 'Update_Board_Attachment');
    Route::match(['get', 'post'], 'Api/Insert_BContent', 'Insert_BContent');
    Route::match(['get', 'post'], 'Api/Update_Edited_BContent', 'Update_Edited_BContent');
    Route::match(['get', 'post'], 'Api/Insert_RContent', 'Insert_RContent');
    Route::match(['get', 'post'], 'Api/Del_bContent_Data', 'Del_bContent_Data');
    Route::match(['get', 'post'], 'Api/del_Reply', 'del_Reply');
});

/* API - shop */
Route::match(['get', 'post'], 'Api/Load_Shop_Medicine', [ApiShopController::class, 'Load_Shop_Medicine']);

/* Mypharm - 약재상 screens (CI4 HerbPharmController, constructor Check_Auth([master, pharm])) */
Route::controller(\App\Http\Controllers\HerbPharmController::class)->middleware('role:master,pharm')->group(function () {
    Route::get('Mypharm', 'herbList');
    Route::get('Mypharm/dashBoard', 'dashBoard');
    Route::get('Mypharm/materialList', 'materialList');
    Route::get('Mypharm/materialLog', 'materialLog');
    Route::get('Mypharm/medicineLog', 'medicineLog');
    Route::get('Mypharm/tradeMaterialList', 'tradeMaterialList');
    Route::get('Mypharm/tradeMedicineList', 'tradeMedicineList');
    Route::get('Mypharm/vendorList', 'vendorList');
    Route::get('Mypharm/customerList', 'customerList');
    Route::get('Mypharm/prodList', 'prodList');
    Route::get('Mypharm/herbList', 'herbList');
    Route::get('Mypharm/herbReg', 'register');
    Route::post('Mypharm/herbReg_Do', 'herbReg_Do');
    Route::get('Mypharm/herbRegAll', 'registerAll');
    Route::get('Mypharm/herb_Edit2', 'herb_Edit2');
    Route::get('Mypharm/herb_Edit', 'herb_Edit');
    Route::post('Mypharm/Herb_Edit_Do', 'Herb_Edit_Do');
    Route::get('Mypharm/orderList', 'orderList');
    Route::get('Mypharm/salesOrderList', 'salesOrderList');
    Route::get('Mypharm/deliveryList', 'deliveryList');
    Route::get('Mypharm/shipList', 'shipList');
    Route::get('Mypharm/statement', 'Statement');
    Route::get('Mypharm/herbstatement', 'HerbStatement');
    Route::get('Mypharm/statementBox', 'statementBox');
    Route::get('Mypharm/statementPallet', 'statementPallet');
    Route::get('Mypharm/burkOrder', 'burkOrder');
    Route::get('Mypharm/settings/prdBarcode', 'prdBarcode');
    Route::get('Mypharm/settings/prdBarcodePreview', 'prdBarcodePreview');
    Route::get('Mypharm/claimList', 'claimList');
    Route::get('Mypharm/deliveryInfo', 'deliveryInfo');
    Route::get('Mypharm/PrnInfo', 'PrnInfo');
    Route::get('Mypharm/setprice', 'SetPrice');
    Route::get('Mypharm/memberlist', 'MemberList');
    Route::get('Mypharm/salesMember', 'salesMember');
});

/* Mydecoc - 탕전실 screens (CI4 HerbDecocController / OrderController, constructor Check_Auth([master, decoc])) */
Route::controller(\App\Http\Controllers\HerbDecocController::class)->middleware('role:master,decoc')->group(function () {
    Route::get('Mydecoc', 'dashBoard');
    Route::get('Mydecoc/dashBoard', 'dashBoard');
    Route::get('Mydecoc/herbList', 'herbList');
    Route::get('Mydecoc/orderList', 'orderList');
    // Order detail: mainList_Do.js / smartOrder_Do.js go here after ordering (was a 404).
    Route::get('Mydecoc/orderList/{odcode}', 'orderList')->where('odcode', '[A-Za-z0-9_-]+');
    Route::get('Mydecoc/orderDetail', 'orderDetail');
    Route::get('Mydecoc/putList', 'putList');
    Route::get('Mydecoc/stockListDecoc', 'stockListDecoc');
    Route::get('Mydecoc/deliveryList', 'deliveryList');
    Route::get('Mydecoc/deliveryStatus', 'deliveryStatus');
    Route::get('Mydecoc/deliveryInfo', 'deliveryInfo');
    Route::get('Mydecoc/confirmOrder', 'confirmOrder');
    Route::get('Mydecoc/claimList', 'claimList');
    Route::get('Mydecoc/return', 'claim');
    Route::get('pop/popMaching', 'popMaching');
});
Route::controller(\App\Http\Controllers\OrderController::class)->middleware('role:master,decoc')->group(function () {
    Route::get('Order/Cart', 'Cart');
    Route::get('Mydecoc/SmartOrder', 'NewSmartOrder');
});

/* Mypage - 디제이메디 master screens (CI4 HerbController, constructor Check_Auth([master])) */
Route::controller(\App\Http\Controllers\HerbController::class)->middleware('role:master')->group(function () {
    Route::get('Mypage', 'dashBoard');
    Route::get('Mypage/dashBoard', 'dashBoard');
    Route::get('Mypage/herbList', 'herbList');
    Route::get('Mypage/herbMatch', 'herbMatch');
    Route::get('Mypage/orderList', 'orderList');
    Route::get('Mypage/deliveryList', 'deliveryList');
    Route::get('Mypage/popReject', 'popReject');
    Route::get('Mypage/popThum', 'popThum');
    Route::get('Mypage/burkOrderForm', 'burkOrderForm');
    Route::get('Mypage/regularOrder', 'regularOrder');
    Route::get('Mypage/claim', 'claim');
    Route::get('Mypage/claimList', 'claimList');
    Route::get('Mypage/reOrder', 'reOrder');
});

/* Board screens (CI4 BoardController, constructor Check_Auth([master, pharm, decoc])) */
Route::controller(\App\Http\Controllers\BoardController::class)->middleware('role:master,pharm,decoc')->group(function () {
    Route::get('Board/bList', 'bList');
    Route::match(['get', 'post'], 'Board/boardForm', 'boardForm');
    Route::match(['get', 'post'], 'Board/boardForm_Do', 'boardForm_Do');
    Route::match(['get', 'post'], 'Board/editForm', 'editForm');
    Route::match(['get', 'post'], 'Board/replyForm', 'replyForm');
    Route::match(['get', 'post'], 'Board/InqForm', 'InqForm');
});

/* Product screens (CI4 CommonController — no Check_Auth, itemDetail is public) */
Route::get('Product/itemDetail', [\App\Http\Controllers\CommonController::class, 'itemDetail']);
Route::get('Product/itemDetail_m', [\App\Http\Controllers\CommonController::class, 'itemDetail_m']);
Route::get('Product/mainHerbList', [\App\Http\Controllers\CommonController::class, 'mainHerbList']);

/*
 | Screen routes whose CI4 controller method does not exist -> 404 in CI4 too (§6-34).
 | Deliberately NOT registered (Laravel answers 404 for any role, like CI4):
 |   Mypharm/prodLog, Mydecoc/cancelOrder, Mydecoc/claim/exchange, Board/board_InqForm, Board/burkOrder
 */
