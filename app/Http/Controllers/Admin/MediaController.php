<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\MediaSafeReplaceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

use App\Models\MediaFolder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class MediaController extends Controller
{
    private const DEFAULT_PER_PAGE = 40;
    private const MAX_PER_PAGE = 120;
    private const FILE_TYPES = ['all', 'document', 'image', 'audio', 'video'];
    private const REJECTED_UPLOAD_MIME_TYPES = ['image/svg+xml'];

    /**
     * MIME types accepted after server-side content sniffing.
     *
     * @var array<int, string>
     */
    private array $allowedUploadMimeTypes = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
        'video/mp4',
        'application/zip',
        'application/x-zip-compressed',
        'multipart/x-zip',
    ];

    public function index(Request $request)
    {
        $query = Media::query();
        $fileType = $this->normalizeFileType((string) $request->get('file_type', 'all'));

        $viewType = $request->get('view_type', 'nested');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function (Builder $q) use ($search) {
                $q->where('path', 'like', "%{$search}%")
                    ->orWhere('alt_text', 'like', "%{$search}%");
            });
        }
        elseif ($viewType === 'flat') {
        // No folder filtering for flat view
        }
        else {
            $query->where('folder_id', $request->get('folder_id'));
        }

        $this->applyFileTypeFilter($query, $fileType);

        // Sorting
        $sortField = $request->get('sort', 'created_at');
        $sortDirection = $request->get('direction', 'desc');
        if (!in_array($sortDirection, ['asc', 'desc'], true)) {
            $sortDirection = 'desc';
        }

        $allowedSorts = ['created_at', 'size', 'path'];
        if (in_array($sortField, $allowedSorts)) {
            $query->orderBy($sortField, $sortDirection);
        }
        $query->orderBy('id', $sortDirection);

        $requestedPerPage = (int) $request->integer('per_page', self::DEFAULT_PER_PAGE);
        $perPage = min(self::MAX_PER_PAGE, max(1, $requestedPerPage));

        $useCursorPagination = $request->wantsJson() && $request->get('pagination') === 'cursor';
        $media = $useCursorPagination
            ? $query->cursorPaginate($perPage)->withQueryString()
            : $query->paginate($perPage)->withQueryString();
        $folders = MediaFolder::with('children')->get();
        $currentFolder = $request->folder_id ?MediaFolder::find($request->folder_id) : null;

        // Subfolders for navigation (only if nested)
        $subfolders = $viewType === 'nested'
            ?MediaFolder::where('parent_id', $request->get('folder_id'))->get()
            : collect([]);

        $data = [
            'media' => $media,
            'folders' => $folders,
            'subfolders' => $subfolders,
            'currentFolder' => $currentFolder,
            'filters' => [
                ...$request->only(['search', 'folder_id', 'sort', 'direction', 'view_type', 'per_page', 'pagination']),
                'file_type' => $fileType,
            ],
        ];

        if ($request->wantsJson()) {
            return $this->jsonSuccess($data, 'media.index_success');
        }

        $previewId = $request->integer('preview');

        return Inertia::render('Admin/Media/Index', [
            ...$data,
            'previewMedia' => $previewId > 0 ? Media::find($previewId) : null,
        ]);
    }

    private function normalizeFileType(string $fileType): string
    {
        return in_array($fileType, self::FILE_TYPES, true) ? $fileType : 'all';
    }

    private function applyFileTypeFilter(Builder $query, string $fileType): void
    {
        if ($fileType === 'all') {
            return;
        }

        if ($fileType === 'image') {
            $query->where('mime', 'like', 'image/%');
            return;
        }

        if ($fileType === 'audio') {
            $query->where('mime', 'like', 'audio/%');
            return;
        }

        if ($fileType === 'video') {
            $query->where('mime', 'like', 'video/%');
            return;
        }

        // Document = everything that is not image/audio/video (including unknown mime).
        $query->where(function (Builder $q) {
            $q->whereNull('mime')
                ->orWhere(function (Builder $mimeQuery) {
                    $mimeQuery->where('mime', 'not like', 'image/%')
                        ->where('mime', 'not like', 'audio/%')
                        ->where('mime', 'not like', 'video/%');
                });
        });
    }

    public function store(Request $request)
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*' => [
                'required',
                'file',
                'extensions:jpeg,png,jpg,gif,webp,pdf,mp4,zip',
                'max:51200',
            ],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'folder_id' => ['nullable', 'exists:media_folders,id']
        ]);

        $uploadedFiles = $request->file('files');

        foreach ($uploadedFiles as $file) {
            $this->validateUploadedFile($file);
        }

        foreach ($uploadedFiles as $file) {
            $checksum = hash_file('sha256', $file->getRealPath()) ?: null;
            $duplicateOfId = null;
            if ($checksum !== null) {
                $duplicateOfId = Media::where('checksum', $checksum)->value('id');
            }
            $path = $file->store('media', 'public');

            Media::create([
                'path' => $path,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'checksum' => $checksum,
                'duplicate_of_id' => $duplicateOfId,
                'alt_text' => $request->alt_text,
                'folder_id' => $request->folder_id
            ]);
        }

        return redirect()->back()->with('success', 'media.upload_success');
    }

    private function validateUploadedFile(UploadedFile $file): void
    {
        if (!$file->isValid() || $file->getSize() <= 0) {
            throw ValidationException::withMessages([
                'files' => ['One of the uploaded files is invalid.'],
            ]);
        }

        $detectedMimeType = (string) $file->getMimeType();
        if (
            in_array($detectedMimeType, self::REJECTED_UPLOAD_MIME_TYPES, true)
            || !in_array($detectedMimeType, $this->allowedUploadMimeTypes, true)
        ) {
            throw ValidationException::withMessages([
                'files' => ['One of the uploaded files has an unsupported MIME type.'],
            ]);
        }
    }

    public function update(Request $request, Media $media)
    {
        $request->validate([
            'alt_text' => ['nullable', 'string', 'max:255'],
            'folder_id' => ['nullable', 'exists:media_folders,id'],
            'filename' => ['nullable', 'string', 'max:255']
        ]);

        $data = $request->only(['alt_text', 'folder_id']);

        // Renaming logic
        if ($request->filled('filename')) {
            $oldPath = $media->path;
            $extension = pathinfo($oldPath, PATHINFO_EXTENSION);
            $newFilename = str($request->filename)->slug() . '.' . $extension;
            $newPath = 'media/' . $newFilename;

            if ($oldPath !== $newPath && !Storage::disk('public')->exists($newPath)) {
                Storage::disk('public')->move($oldPath, $newPath);
                $data['path'] = $newPath;
            }
        }

        $media->update($data);

        return redirect()->back()->with('success', 'media.update_success');
    }

    public function storeFolder(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'exists:media_folders,id']
        ]);

        MediaFolder::create([
            'name' => $request->name,
            'parent_id' => $request->parent_id
        ]);

        return redirect()->back()->with('success', 'media.folder_create_success');
    }

    public function updateFolder(Request $request, MediaFolder $folder)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'exists:media_folders,id']
        ]);

        $folder->update([
            'name' => $request->name,
            'slug' => str($request->name)->slug(),
            'parent_id' => $request->has('parent_id') ? $request->parent_id : $folder->parent_id
        ]);

        return redirect()->back()->with('success', 'media.folder_update_success');
    }

    public function destroyFolder(MediaFolder $folder)
    {
        $folder->delete();
        return redirect()->back()->with('success', 'media.folder_delete_success');
    }

    public function destroy(Media $media)
    {
        if ($media->path && Storage::disk('public')->exists($media->path)) {
            Storage::disk('public')->delete($media->path);
        }
        $media->delete();

        return redirect()->back()->with('success', 'media.delete_success');
    }

    public function bulkAction(Request $request)
    {
        $request->validate([
            'media_ids' => ['nullable', 'array'],
            'folder_ids' => ['nullable', 'array'],
            'action' => ['required', 'string', 'in:delete,move'],
            'target_folder_id' => ['nullable', 'exists:media_folders,id']
        ]);

        $mediaIds = $request->input('media_ids', []);
        $folderIds = $request->input('folder_ids', []);

        if ($request->action === 'delete') {
            $media = Media::whereIn('id', $mediaIds)->get();
            foreach ($media as $item) {
                if ($item->path && Storage::disk('public')->exists($item->path)) {
                    Storage::disk('public')->delete($item->path);
                }
                $item->delete();
            }

            MediaFolder::whereIn('id', $folderIds)->delete();

            return redirect()->back()->with('success', 'media.bulk_delete_success');
        }

        if ($request->action === 'move') {
            $targetFolderId = $request->input('target_folder_id');

            Media::whereIn('id', $mediaIds)->update(['folder_id' => $targetFolderId]);
            MediaFolder::whereIn('id', $folderIds)->update(['parent_id' => $targetFolderId]);

            return redirect()->back()->with('success', 'media.bulk_move_success');
        }

        return redirect()->back();
    }

    public function safeReplace(Request $request, Media $media, MediaSafeReplaceService $service)
    {
        $validated = $request->validate([
            'target_media_id' => ['required', 'exists:media,id'],
            'delete_source' => ['nullable', 'boolean'],
        ]);

        $targetMedia = Media::findOrFail($validated['target_media_id']);
        $deleteSource = (bool) ($validated['delete_source'] ?? false);

        if ((int) $targetMedia->id === (int) $media->id) {
            return $this->jsonError('Source and target media must be different.', [], 422);
        }

        $sourceChecksum = $media->checksum;
        $targetChecksum = $targetMedia->checksum;
        if (!$sourceChecksum || !$targetChecksum || $sourceChecksum !== $targetChecksum) {
            return $this->jsonError('Safe replace requires matching checksum on source and target media.', [], 422);
        }

        $summary = DB::transaction(function () use ($service, $media, $targetMedia, $deleteSource) {
            $result = $service->replacePathReferences($media->path, $targetMedia->path);

            $media->duplicate_of_id = $targetMedia->id;
            $media->save();

            if ($deleteSource) {
                if ($media->path !== $targetMedia->path && Storage::disk('public')->exists($media->path)) {
                    Storage::disk('public')->delete($media->path);
                }
                $media->delete();
            }

            return $result;
        });

        if ($request->wantsJson()) {
            return $this->jsonSuccess([
                'replaced_models' => $summary,
            ], 'media.safe_replace_success');
        }

        return redirect()->back()->with('success', 'media.update_success');
    }
}
