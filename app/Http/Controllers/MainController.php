<?php

namespace App\Http\Controllers;

use App\Libraries\Form;

/**
 * Port of CI4 App\Controllers\MainController.
 * Only Main() is routed in CI4; Main1/Main2/MainPharm were unrouted and are not ported.
 */
class MainController extends Controller
{
    public function Main()
    {
        $sessinarr = $this->GetSessionData();
        if (! ($sessinarr['islogin'] ?? false)) {
            return fn_Href('/intro');
        }

        $form = new Form();
        $main_data = [
            'meta' => $form->fnMake_Meta(['h_title' => MAIN_COM_TITLE, 'h_type' => 1]),
            'header' => $form->fnMake_Header($sessinarr),
            'left_menu' => $form->fnMake_Left($sessinarr),
            'body' => '',
        ];

        return fn_MobileCheck()
            ? view('mobile.common.react_container', $main_data)
            : view('web.common.main_View', $main_data);
    }
}
