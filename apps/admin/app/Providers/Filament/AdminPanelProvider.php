<?php
namespace App\Providers\Filament;
use Filament\{Panel,PanelProvider};
use Filament\Http\Middleware\{Authenticate,DisableBladeIconComponents,DispatchServingFilamentEvent};
use Illuminate\Cookie\Middleware\{AddQueuedCookiesToResponse,EncryptCookies};
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
class AdminPanelProvider extends PanelProvider {
    public function panel(Panel $panel): Panel {
        return $panel->default()->id('admin')->path('admin')->login()->profile()
            ->renderHook(\Filament\View\PanelsRenderHook::HEAD_END, fn()=>new \Illuminate\Support\HtmlString('<script src="'.asset('js/blog/chunked-video.js?v=1').'"></script>'))
            ->brandName('GOOGOL Blog')->colors(['primary'=>\Filament\Support\Colors\Color::Blue])
            ->discoverResources(in:app_path('Filament/Resources'),for:'App\\Filament\\Resources')
            ->discoverPages(in:app_path('Filament/Pages'),for:'App\\Filament\\Pages')
            ->pages([\Filament\Pages\Dashboard::class])
            ->widgets([\App\Filament\Widgets\SiteOverview::class, \App\Filament\Widgets\RecentContent::class])
            ->middleware([EncryptCookies::class,AddQueuedCookiesToResponse::class,StartSession::class,
                ShareErrorsFromSession::class,VerifyCsrfToken::class,SubstituteBindings::class,
                DisableBladeIconComponents::class,DispatchServingFilamentEvent::class])
            ->authMiddleware([Authenticate::class]);
    }
}
