<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLoanRequest;
use App\Http\Requests\UpdateLoanRequest;
use App\Models\Loan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanController extends Controller
{
    /**
     * GET /api/loans - menampilkan semua data peminjaman.
     */
    public function index(): JsonResponse
    {
        $loans = Loan::with(['book', 'user:id,name,email'])
            ->latest()
            ->get();

        return response()->json($loans);
    }

    /**
     * POST /api/loans - membuat peminjaman baru untuk pengguna yang sedang login.
     */
    public function store(StoreLoanRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['status'] = $data['status'] ?? 'Dipinjam';

        $loan = $request->user()->loans()->create($data);
        $loan->load(['book', 'user:id,name,email']);

        return response()->json($loan, 201);
    }

    /**
     * GET /api/loans/{id} - menampilkan detail satu peminjaman.
     */
    public function show(int|string $id): JsonResponse
    {
        $loan = $this->findLoan($id);
        $loan->load(['book', 'user:id,name,email']);

        return response()->json($loan);
    }

    /**
     * PATCH /api/loans/{id} - mengubah data peminjaman milik pengguna yang login.
     */
    public function update(UpdateLoanRequest $request, int|string $id): JsonResponse
    {
        $loan = $this->findOwnedLoan($request, $id);
        $loan->update($request->validated());
        $loan->load(['book', 'user:id,name,email']);

        return response()->json($loan);
    }

    /**
     * DELETE /api/loans/{id} - menghapus data peminjaman milik pengguna yang login.
     */
    public function destroy(Request $request, int|string $id): JsonResponse
    {
        $this->findOwnedLoan($request, $id)->delete();

        return response()->json(['message' => 'Peminjaman berhasil dihapus']);
    }

    /**
     * Cari data peminjaman atau kirim 404.
     */
    private function findLoan(int|string $id): Loan
    {
        $loan = Loan::find($id);
        if (! $loan) {
            abort(404, 'Peminjaman tidak ditemukan');
        }

        return $loan;
    }

    /**
     * Pastikan hanya pemilik peminjaman yang boleh mengubah atau menghapus.
     */
    private function findOwnedLoan(Request $request, int|string $id): Loan
    {
        $loan = $this->findLoan($id);
        if ($loan->user_id != $request->user()->id) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses peminjaman ini');
        }

        return $loan;
    }
}
