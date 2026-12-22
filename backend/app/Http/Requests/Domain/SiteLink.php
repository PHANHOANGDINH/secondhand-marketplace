<?php

namespace App\Http\Requests\Domain;

/** Đường dẫn quản trị viên nhập: một trang của sàn ("/products") hoặc địa chỉ https. */
class SiteLink
{
    public const RULES = ['nullable', 'string', 'max:500', 'regex:#^(/(?![/\\\\])[^\s<>"\\\\]*|https://[^\s<>"\\\\]+)$#D'];
}
