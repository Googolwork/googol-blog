<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Transfers;
use App\Services\Transfer\{ContentArchive, ContentImport, PackageError, SamplePackage};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{File, Storage};
use Illuminate\Support\Str;
use Throwable;

final class TransferController extends Controller
{
    private function path(string $id): string
    {
        abort_unless(Str::isUuid($id), 404);
        $dir = Storage::disk('local')->path('transfers');
        File::ensureDirectoryExists($dir, 0700);
        return $dir.'/'.$id.'.zip';
    }

    public function preview(Request $request, SamplePackage $sample, ContentImport $import)
    {
        $useSample = $request->boolean('sample');
        if (!$useSample) {
            $request->validate(['archive'=>'required|file|max:524288|extensions:zip']);
        }
        $id = (string) Str::uuid();
        $file = $this->path($id);
        try {
            if ($useSample) {
                $sample->write($file);
            } else {
                $request->file('archive')->move(dirname($file), basename($file));
            }
            $preview = $import->preview($file);
            $this->discard($request);
            $request->session()->put('transfer', [
                'id'=>$id, 'owner'=>$request->user()->id, 'sample'=>$useSample,
                'preview'=>$preview, 'expires'=>now()->addMinutes(30)->timestamp,
            ]);
            return redirect(Transfers::getUrl());
        } catch (Throwable $error) {
            File::delete($file);
            return $this->failure($error);
        }
    }

    public function confirm(Request $request, ContentImport $service)
    {
        $pending = $request->session()->get('transfer');
        if (!$pending || $pending['owner'] !== $request->user()->id || $pending['id'] !== $request->input('id') ||
            $pending['expires'] < now()->timestamp || !is_file($this->path($pending['id']))) {
            return redirect(Transfers::getUrl())->with('transfer_error', '预览已过期或被替换，请重新选择文件。');
        }
        if ($request->boolean('cancel')) {
            $this->discard($request);
            return redirect(Transfers::getUrl());
        }
        try {
            $result = $service->apply($this->path($pending['id']), $pending['preview']['fingerprint'],
                $request->input('conflicts') === 'rename', $request->boolean('display'), $pending['sample']);
            $this->discard($request);
            return redirect(Transfers::getUrl())->with('transfer_ok', $result['already'] ? '这个内容包已导入，未新增重复内容。' :
                "已导入 {$result['imported']} 条，跳过 {$result['skipped']} 条。");
        } catch (Throwable $error) {
            return $this->failure($error);
        }
    }

    private function discard(Request $request): void
    {
        if ($pending = $request->session()->pull('transfer')) {
            File::delete($this->path($pending['id']));
        }
    }

    public function export(Request $request, ContentArchive $archive)
    {
        $private = $request->boolean('nonpublic');
        if ($private && !$request->boolean('confirm_private')) {
            return redirect(Transfers::getUrl())->with('transfer_error', '请再次确认需要导出未公开内容。');
        }
        $file = $this->path((string) Str::uuid());
        try {
            $archive->export($file, $private, $request->boolean('display'));
            $name = 'googol-'.($private ? 'private-' : 'public-').now()->format('Ymd-His').'.zip';
            return response()->download($file, $name, ['Content-Type'=>'application/zip'])
                ->deleteFileAfterSend();
        } catch (Throwable $error) {
            File::delete($file);
            return $this->failure($error);
        }
    }

    public function undo(Request $request, ContentImport $service)
    {
        $request->validate(['batch'=>'required|integer','confirm'=>'accepted']);
        try {
            $result = $service->undoSample((int) $request->input('batch'));
            return redirect(Transfers::getUrl())->with('transfer_ok',
                "已移除 {$result['removed']} 条示例，保留 {$result['kept']} 条已修改内容。");
        } catch (Throwable $error) {
            return $this->failure($error);
        }
    }

    private function failure(Throwable $error)
    {
        if (!$error instanceof PackageError) report($error);
        return redirect(Transfers::getUrl())->with('transfer_error', $error instanceof PackageError ?
            $error->getMessage() : '处理失败，请检查磁盘空间和后台日志后重试。');
    }
}
