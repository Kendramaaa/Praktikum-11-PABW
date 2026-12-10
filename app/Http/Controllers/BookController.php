<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookController extends Controller
{
    /**
     * GET /api/books - menampilkan semua data buku.
     */
    public function index(): JsonResponse
    {
        return response()->json(Book::latest()->get());
    }

    /**
     * POST /api/books - menambah buku baru (opsional dengan sampul).
     */
    public function store(StoreBookRequest $request): JsonResponse
    {
        $data = $request->safe()->only(['judul', 'penulis', 'penerbit', 'tahun_terbit', 'stok']);

        if ($request->hasFile('cover')) {
            $data['cover'] = $this->storeCover($request->file('cover'));
        }

        $book = Book::create($data);

        return response()->json($book, 201);
    }

    /**
     * GET /api/books/{id} - menampilkan satu buku berdasarkan id.
     */
    public function show(int|string $id): JsonResponse
    {
        return response()->json($this->findBook($id));
    }

    /**
     * PATCH /api/books/{id} (atau POST + _method=PATCH untuk form-data) - mengubah data buku.
     */
    public function update(UpdateBookRequest $request, int|string $id): JsonResponse
    {
        $book = $this->findBook($id);
        $data = $request->safe()->only(['judul', 'penulis', 'penerbit', 'tahun_terbit', 'stok']);

        if ($request->hasFile('cover')) {
            $this->deleteCover($book);
            $data['cover'] = $this->storeCover($request->file('cover'));
        } elseif ($request->boolean('remove_cover')) {
            $this->deleteCover($book);
            $data['cover'] = null;
        }

        $book->update($data);

        return response()->json($book);
    }

    /**
     * DELETE /api/books/{id} - menghapus data buku beserta file sampulnya.
     */
    public function destroy(int|string $id): JsonResponse
    {
        $book = $this->findBook($id);

        if ($book->loans()->exists()) {
            return response()->json([
                'message' => 'Buku tidak dapat dihapus karena masih memiliki data peminjaman',
            ], 409);
        }

        $this->deleteCover($book);
        $book->delete();

        return response()->json(['message' => 'Buku berhasil dihapus']);
    }

    /**
     * GET /api/books/{id}/cover - membuka file sampul buku secara publik.
     */
    public function cover(int|string $id): StreamedResponse
    {
        $book = $this->findBook($id);

        if (! $book->cover || ! Storage::disk('local')->exists($book->cover)) {
            abort(404, 'Sampul buku tidak ditemukan');
        }

        return Storage::disk('local')->response($book->cover, basename($book->cover), [], 'inline');
    }

    /**
     * Cari buku berdasarkan id atau kirim 404.
     */
    private function findBook(int|string $id): Book
    {
        $book = Book::find($id);
        if (! $book) {
            abort(404, 'Buku tidak ditemukan');
        }

        return $book;
    }

    /**
     * Simpan file sampul buku ke storage/app/private/covers.
     */
    private function storeCover(UploadedFile $file): string
    {
        return $file->store('covers', 'local');
    }

    /**
     * Hapus file sampul buku lama dari storage jika ada.
     */
    private function deleteCover(Book $book): void
    {
        if ($book->cover) {
            Storage::disk('local')->delete($book->cover);
        }
    }
}
