<?php
namespace App\Http\Controllers;
use App\Models\GuestbookEntry;
use Illuminate\Http\Request;
class GuestbookController extends Controller {
    public function index() {
        return response()->json(GuestbookEntry::where('status','approved')->latest()->select(['id','name','body','created_at'])->simplePaginate(30));
    }
    public function store(Request $request) {
        abort_unless($request->isJson(),415);
        $data = $request->validate(['name'=>'required|string|max:60','body'=>'required|string|max:1000','website'=>'nullable|string|max:0']);
        GuestbookEntry::create(['name'=>strip_tags($data['name']),'body'=>strip_tags($data['body']),'status'=>'pending']);
        return response()->json(['message'=>'留言已提交，审核通过后显示。'],202);
    }
}
