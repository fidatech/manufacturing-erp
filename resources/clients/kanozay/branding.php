<?php

// Kanozay Foods Manufacturing: what is printed on their sales bills.
// Applied on the kanozay site by `php artisan app:client-branding kanozay` (run by every deploy).
// The pictures replace the ones in Settings → Company whenever a file here changes;
// the texts are only filled in where Settings → Company is still empty, so changes made there are kept.

return [
    'pictures' => [
        'company_logo_invoice' => 'invoice-logo.png',   // black and white, across the top of sales bills
        'company_invoice_qr' => 'invoice-qr.png',       // https://wa.me/message/KKJH3IT7ZWULE1?src=qr
    ],
    'settings' => [
        'company_name' => 'Kanozay Foods Manufacturing',
        'company_name_local' => 'تولید مواد غذایی کانوزی',
        'company_phone' => '+93 783 337 018',
        'company_email' => 'Info@kanozay.com',
        'company_email_2' => 'hameed5426@gmail.com',
        'company_address' => 'Bagrami area District 22, Kabul, Afghanistan',
        'company_address_local' => 'سرک اول حسین خیل ،قریه علی دینخیل بگرامی ناحیه ۲۲ کابل، افغانستان',
        'invoice_note' => 'نوت: جنس فروخته شده بعد از ۱۰ روز پس ګرفته نمیشود و هیچ نوع ضمانت نداره',
    ],
];
