<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'judul'        => ['sometimes', 'required', 'string', 'max:200'],
            'penulis'      => ['sometimes', 'required', 'string', 'max:150'],
            'penerbit'     => ['sometimes', 'required', 'string', 'max:150'],
            'tahun_terbit' => ['sometimes', 'required', 'integer', 'digits:4', 'min:1900', 'max:2100'],
            'stok'         => ['sometimes', 'required', 'integer', 'min:0'],
            'cover'        => ['nullable', 'file', 'max:2048', 'mimes:jpg,jpeg,png'],
            'remove_cover' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Custom validation messages for cover upload.
     */
    public function messages(): array
    {
        return [
            'cover.max'      => 'Ukuran sampul buku maksimal 2 MB.',
            'cover.mimes'    => 'Format sampul buku harus jpg, jpeg, atau png.',
            'cover.uploaded' => 'Sampul buku gagal diunggah, periksa ukuran file.',
        ];
    }
}
