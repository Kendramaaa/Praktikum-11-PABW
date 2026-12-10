<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiPustakaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_register_login_me_and_logout_flow(): void
    {
        // Register
        $registerResponse = $this->postJson('/api/auth/register', [
            'name'     => 'Budi Santoso',
            'email'    => 'budi@example.com',
            'password' => 'praktikum123',
        ]);

        $registerResponse->assertStatus(201)
            ->assertJsonPath('message', 'Registrasi berhasil')
            ->assertJsonPath('user.email', 'budi@example.com');

        $user = User::where('email', 'budi@example.com')->first();
        $this->assertNotNull($user);
        $this->assertNotSame('praktikum123', $user->password);
        $this->assertTrue(Hash::check('praktikum123', $user->password));

        // Duplicate email -> 409
        $this->postJson('/api/auth/register', [
            'name'     => 'Budi Duplikat',
            'email'    => 'budi@example.com',
            'password' => 'praktikum123',
        ])->assertStatus(409);

        // Wrong password -> 401
        $this->postJson('/api/auth/login', [
            'email'    => 'budi@example.com',
            'password' => 'salah12345',
        ])->assertStatus(401);

        // Login -> 200 with token
        $loginResponse = $this->postJson('/api/auth/login', [
            'email'    => 'budi@example.com',
            'password' => 'praktikum123',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonStructure(['message', 'token_type', 'access_token', 'user']);

        $token = $loginResponse->json('access_token');

        // Profile with token -> 200
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('email', 'budi@example.com');

        // Logout -> 200
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertStatus(200);

        // Clear cached auth guard before reusing invalidated token
        $this->app['auth']->forgetGuards();

        // Reuse revoked token -> 401
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(401);
    }

    public function test_books_public_read_protected_write_validation_and_cover_upload(): void
    {
        Storage::fake('local');

        // Unauthenticated write -> 401
        $this->postJson('/api/books', [
            'judul'        => 'Tanpa Token',
            'penulis'      => 'Penulis',
            'penerbit'     => 'Penerbit',
            'tahun_terbit' => 2024,
            'stok'         => 5,
        ])->assertStatus(401);

        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        // Invalid stok (non-numeric) & empty judul -> 422
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/books', [
                'judul'        => '',
                'penulis'      => 'Penulis',
                'penerbit'     => 'Penerbit',
                'tahun_terbit' => 2024,
                'stok'         => 'abc',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['judul', 'stok']);

        // Invalid cover extension -> 422
        $invalidFile = UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf');
        $this->withHeader('Authorization', "Bearer {$token}")
            ->post('/api/books', [
                'judul'        => 'Buku Salah Format',
                'penulis'      => 'Penulis',
                'penerbit'     => 'Penerbit',
                'tahun_terbit' => 2024,
                'stok'         => 3,
                'cover'        => $invalidFile,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cover']);

        // Cover > 2 MB -> 422
        $tooBigFile = UploadedFile::fake()->create('besar.jpg', 2500, 'image/jpeg');
        $this->withHeader('Authorization', "Bearer {$token}")
            ->post('/api/books', [
                'judul'        => 'Buku Terlalu Besar',
                'penulis'      => 'Penulis',
                'penerbit'     => 'Penerbit',
                'tahun_terbit' => 2024,
                'stok'         => 3,
                'cover'        => $tooBigFile,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cover']);

        // Create book with valid jpg cover -> 201
        $validCover = UploadedFile::fake()->image('sampul.jpg', 200, 300);
        $createResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->post('/api/books', [
                'judul'        => 'Pemrograman Laravel',
                'penulis'      => 'Budi Santoso',
                'penerbit'     => 'Telkom Press',
                'tahun_terbit' => 2025,
                'stok'         => 10,
                'cover'        => $validCover,
            ], ['Accept' => 'application/json']);

        $createResponse->assertStatus(201)
            ->assertJsonMissing(['cover'])
            ->assertJsonPath('judul', 'Pemrograman Laravel');

        $bookId = $createResponse->json('id');
        $book = Book::findOrFail($bookId);
        $firstCoverPath = $book->cover;

        $this->assertNotNull($firstCoverPath);
        Storage::disk('local')->assertExists($firstCoverPath);
        $this->assertSame(url("/api/books/{$bookId}/cover"), $createResponse->json('cover_url'));

        // Public GET /api/books, /api/books/{id}, /api/books/{id}/cover (no token)
        $this->getJson('/api/books')->assertStatus(200)->assertJsonCount(1);
        $this->getJson("/api/books/{$bookId}")->assertStatus(200)->assertJsonPath('judul', 'Pemrograman Laravel');
        $this->get("/api/books/{$bookId}/cover")->assertStatus(200);
        $this->getJson('/api/books/9999')->assertStatus(404);

        // Replace cover via POST + _method=PATCH -> old cover deleted, new cover stored
        $newCover = UploadedFile::fake()->image('sampul-baru.png', 200, 300);
        $this->withHeader('Authorization', "Bearer {$token}")
            ->post("/api/books/{$bookId}", [
                '_method' => 'PATCH',
                'judul'   => 'Pemrograman Laravel Edisi 2',
                'cover'   => $newCover,
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('judul', 'Pemrograman Laravel Edisi 2');

        $book->refresh();
        $secondCoverPath = $book->cover;
        $this->assertNotSame($firstCoverPath, $secondCoverPath);
        Storage::disk('local')->assertMissing($firstCoverPath);
        Storage::disk('local')->assertExists($secondCoverPath);

        // Delete book -> cover also deleted
        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/books/{$bookId}")
            ->assertStatus(200);

        Storage::disk('local')->assertMissing($secondCoverPath);
        $this->assertDatabaseMissing('books', ['id' => $bookId]);
    }

    public function test_loans_require_auth_validate_input_and_enforce_ownership(): void
    {
        $budi = User::factory()->create(['email' => 'budi@example.com']);
        $andi = User::factory()->create(['email' => 'andi@example.com']);

        $budiToken = $budi->createToken('budi')->plainTextToken;
        $andiToken = $andi->createToken('andi')->plainTextToken;

        $book = Book::create([
            'judul'        => 'Basis Data',
            'penulis'      => 'Andi Pratama',
            'penerbit'     => 'Informatika',
            'tahun_terbit' => 2024,
            'stok'         => 4,
        ]);

        // Unauthenticated loan requests -> 401
        $this->getJson('/api/loans')->assertStatus(401);
        $this->postJson('/api/loans', [])->assertStatus(401);

        // Invalid payload -> 422
        $this->withHeader('Authorization', "Bearer {$budiToken}")
            ->postJson('/api/loans', [
                'book_id'        => 9999,
                'tanggal_pinjam' => 'bukan-tanggal',
                'status'         => 'Hilang',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['book_id', 'tanggal_pinjam', 'status']);

        // Budi creates loan -> 201
        $loanResponse = $this->withHeader('Authorization', "Bearer {$budiToken}")
            ->postJson('/api/loans', [
                'book_id'        => $book->id,
                'tanggal_pinjam' => '2026-12-10',
            ]);

        $loanResponse->assertStatus(201)
            ->assertJsonPath('user_id', $budi->id)
            ->assertJsonPath('book_id', $book->id)
            ->assertJsonPath('status', 'Dipinjam');

        $loanId = $loanResponse->json('id');

        // Clear cached auth guard before switching to Andi's token in the same test
        $this->app['auth']->forgetGuards();

        // Andi tries to update or delete Budi's loan -> 403 Forbidden
        $this->withHeader('Authorization', "Bearer {$andiToken}")
            ->patchJson("/api/loans/{$loanId}", [
                'status' => 'Dikembalikan',
            ])
            ->assertStatus(403);

        $this->withHeader('Authorization', "Bearer {$andiToken}")
            ->deleteJson("/api/loans/{$loanId}")
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();

        // Budi updates his own loan -> 200
        $this->withHeader('Authorization', "Bearer {$budiToken}")
            ->patchJson("/api/loans/{$loanId}", [
                'tanggal_kembali' => '2026-12-15',
                'status'          => 'Dikembalikan',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'Dikembalikan')
            ->assertJsonPath('tanggal_kembali', '2026-12-15');

        // Budi deletes his own loan -> 200
        $this->withHeader('Authorization', "Bearer {$budiToken}")
            ->deleteJson("/api/loans/{$loanId}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('loans', ['id' => $loanId]);
    }
}
