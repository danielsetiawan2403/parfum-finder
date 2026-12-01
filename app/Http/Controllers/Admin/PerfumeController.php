<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Perfume;
use App\Models\StockLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PerfumeController extends Controller
{
    // Foto yang diunggah admin disimpan di sini. Foto bawaan seeder
    // (images/parfum/xxx.png) tidak pernah dihapus oleh admin panel.
    private const UPLOAD_DIR = 'images/parfum/uploads';

    private const DEFAULT_CATEGORIES = ['Pria', 'Wanita', 'Unisex'];

    // Daftar parfum + pencarian nama + filter kategori.
    public function index(Request $request)
    {
        $q        = trim((string) $request->query('q', ''));
        $kategori = $request->query('kategori');

        $perfumes = Perfume::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->when($kategori, fn ($query) => $query->where('category', $kategori))
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.perfumes.index', [
            'perfumes'   => $perfumes,
            'q'          => $q,
            'kategori'   => $kategori,
            'categories' => $this->categories(),
        ]);
    }

    public function create()
    {
        $perfume = new Perfume(['stock' => 15]);

        return view('admin.perfumes.create', [
            'perfume'    => $perfume,
            'categories' => $this->categories(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $stockNote = trim((string) $request->input('stock_note', '')) ?: 'Stok awal saat tambah parfum';

        $data['image'] = $request->hasFile('image')
            ? $this->storeImage($request->file('image'), $data['name'])
            : null;

        DB::transaction(function () use ($data, $request, $stockNote) {
            $perfume = Perfume::create($data);

            StockLog::create([
                'perfume_id'   => $perfume->id,
                'user_id'      => $request->user()->id,
                'change'       => (int) $perfume->stock,
                'stock_before' => 0,
                'stock_after'  => (int) $perfume->stock,
                'reason'       => $stockNote,
                'created_at'   => now(),
            ]);
        });

        return redirect()->route('admin.perfumes.index')
            ->with('success', "Parfum \"{$data['name']}\" berhasil ditambahkan.");
    }

    public function edit(Perfume $perfume)
    {
        $stockLogs = $perfume->stockLogs()
            ->with('user')
            ->latest('id')
            ->limit(15)
            ->get();

        return view('admin.perfumes.edit', [
            'perfume'    => $perfume,
            'categories' => $this->categories(),
            'stockLogs'  => $stockLogs,
        ]);
    }

    public function update(Request $request, Perfume $perfume): RedirectResponse
    {
        $data      = $this->validated($request);
        $oldImage  = $perfume->image;
        $oldStock  = (int) $perfume->stock;
        $newStock  = (int) $data['stock'];
        $stockNote = trim((string) $request->input('stock_note', '')) ?: 'Penyesuaian stok oleh admin';

        // Tanpa file baru, foto lama tetap dipakai.
        if ($request->hasFile('image')) {
            $data['image'] = $this->storeImage($request->file('image'), $data['name']);
        }

        DB::transaction(function () use ($perfume, $data, $oldStock, $newStock, $request, $stockNote) {
            $perfume->update($data);

            // MR-09: Catat siapa dan kapan admin mengubah stok parfum.
            if ($oldStock !== $newStock) {
                StockLog::create([
                    'perfume_id'   => $perfume->id,
                    'user_id'      => $request->user()->id,
                    'change'       => $newStock - $oldStock,
                    'stock_before' => $oldStock,
                    'stock_after'  => $newStock,
                    'reason'       => $stockNote,
                    'created_at'   => now(),
                ]);
            }
        });

        if ($request->hasFile('image')) {
            $this->deleteUploadedImage($oldImage);
        }

        return redirect()->route('admin.perfumes.index')
            ->with('success', "Parfum \"{$perfume->name}\" berhasil diperbarui.");
    }

    public function destroy(Perfume $perfume): RedirectResponse
    {
        $name  = $perfume->name;
        $image = $perfume->image;

        $perfume->delete(); // ulasan parfum ini ikut terhapus (cascade); item pesanan tetap aman (nullOnDelete)

        $this->deleteUploadedImage($image);

        return redirect()->route('admin.perfumes.index')
            ->with('success', "Parfum \"{$name}\" dihapus.");
    }

    // ---------------------------------------------------------------

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'         => ['required', 'string', 'max:255'],
            'category'     => ['required', 'string', Rule::in($this->categories())],
            'price'        => ['required', 'integer', 'min:0', 'max:999999999'],
            'stock'        => ['required', 'integer', 'min:0', 'max:999999'],
            'top_notes'    => ['nullable', 'string', 'max:1000'],
            'middle_notes' => ['nullable', 'string', 'max:1000'],
            'base_notes'   => ['nullable', 'string', 'max:1000'],
            'description'  => ['nullable', 'string', 'max:3000'],
            'image'        => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'stock_note'   => ['nullable', 'string', 'max:255'],
        ], [
            'name.required'     => 'Nama parfum wajib diisi.',
            'name.max'          => 'Nama parfum maksimal 255 karakter.',
            'category.required' => 'Pilih kategori parfum.',
            'category.in'       => 'Kategori yang dipilih tidak valid.',
            'price.required'    => 'Harga wajib diisi.',
            'price.integer'     => 'Harga harus berupa angka bulat, tanpa titik atau koma.',
            'price.min'         => 'Harga tidak boleh negatif.',
            'price.max'         => 'Harga terlalu besar.',
            'stock.required'    => 'Stok wajib diisi.',
            'stock.integer'     => 'Stok harus berupa angka bulat.',
            'stock.min'         => 'Stok tidak boleh negatif.',
            'stock.max'         => 'Stok terlalu besar.',
            'top_notes.max'     => 'Top notes maksimal 1000 karakter.',
            'middle_notes.max'  => 'Middle notes maksimal 1000 karakter.',
            'base_notes.max'    => 'Base notes maksimal 1000 karakter.',
            'description.max'   => 'Deskripsi maksimal 3000 karakter.',
            'image.image'       => 'File harus berupa gambar.',
            'image.mimes'       => 'Format foto harus JPG, PNG, atau WEBP.',
            'image.max'         => 'Ukuran foto maksimal 2 MB.',
        ]);

        // File & catatan stok ditangani terpisah; teks kosong disimpan sebagai NULL.
        unset($data['image'], $data['stock_note']);

        foreach (['top_notes', 'middle_notes', 'base_notes', 'description'] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? trim($data[$field]) : null;
        }

        $data['name'] = trim($data['name']);

        return $data;
    }

    // Kategori bawaan + kategori yang sudah ada di database.
    private function categories()
    {
        return collect(self::DEFAULT_CATEGORIES)
            ->merge(Perfume::query()->whereNotNull('category')->distinct()->pluck('category'))
            ->unique()
            ->values();
    }

    private function storeImage(UploadedFile $file, string $name): string
    {
        File::ensureDirectoryExists(public_path(self::UPLOAD_DIR));

        $filename = (Str::slug($name) ?: 'parfum')
            . '-' . Str::lower(Str::random(6))
            . '.' . $file->extension();

        $file->move(public_path(self::UPLOAD_DIR), $filename);

        return self::UPLOAD_DIR . '/' . $filename;
    }

    // Hapus file hanya jika hasil unggahan admin dan tidak dipakai parfum lain.
    private function deleteUploadedImage(?string $path): void
    {
        if (! $path || ! str_starts_with($path, self::UPLOAD_DIR . '/')) {
            return;
        }

        if (Perfume::where('image', $path)->exists()) {
            return;
        }

        $full = public_path($path);

        if (File::isFile($full)) {
            File::delete($full);
        }
    }
}
