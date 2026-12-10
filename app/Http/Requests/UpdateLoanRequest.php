<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLoanRequest extends FormRequest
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
            'book_id'         => ['sometimes', 'required', 'integer', 'exists:books,id'],
            'tanggal_pinjam'  => ['sometimes', 'required', 'date'],
            'tanggal_kembali' => ['sometimes', 'nullable', 'date'],
            'status'          => ['sometimes', 'required', 'in:Dipinjam,Dikembalikan'],
        ];
    }
}
