<?php
namespace App\Filament\Pages;
use App\Models\Setting; use App\Services\Publisher; use Filament\Pages\Page; use Filament\Notifications\Notification;
class SiteSettings extends Page {
 protected static string|\BackedEnum|null $navigationIcon=\Filament\Support\Icons\Heroicon::OutlinedCog6Tooth; protected static ?string $title='站点设置'; protected string $view='filament.pages.site-settings'; public array $data=[];
 public function mount():void{$this->data=Setting::site();$this->data['socials_text']=implode("\n",array_map(fn($item)=>$item['label'].'|'.$item['url'],$this->data['socials']));}
 public function save():void{$this->validate(['data.title'=>'required|string|max:80','data.author'=>'required|string|max:80','data.description'=>'required|string|max:240','data.url'=>'required|url:http,https','data.timezone'=>'required|timezone','data.postsPerIndex'=>'required|integer|min:1|max:20','data.about'=>'nullable|string|max:50000','data.footer'=>'nullable|string|max:120','data.socials_text'=>'nullable|string|max:5000']);$data=$this->data;$data['socials']=[];foreach(preg_split('/\R/',$data['socials_text']??'')?:[] as $line){if(trim($line)==='')continue;[$label,$url]=array_pad(explode('|',$line,2),2,'');validator(['url'=>$url,'label'=>$label],['url'=>'required|url:https','label'=>'required|max:40'])->validate();$data['socials'][]=['label'=>$label,'url'=>$url];}unset($data['socials_text']);Setting::updateOrCreate(['key'=>'site'],['value'=>$data]);app(Publisher::class)->request();Notification::make()->title('已保存并加入发布队列')->success()->send();}
}
