<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public bool $open = false;

    #[Computed]
    public function unreadCount(): int
    {
        return Auth::user()?->unreadNotifications()->count() ?? 0;
    }

    #[Computed]
    public function notifications()
    {
        return Auth::user()
            ?->notifications()
            ->latest()
            ->limit(15)
            ->get() ?? collect();
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function markAsRead(string $id): void
    {
        $notification = Auth::user()?->notifications()->find($id);
        if (! $notification) return;

        $notification->markAsRead();

        unset($this->unreadCount, $this->notifications);

        $url = $notification->data['url'] ?? null;
        if ($url) {
            $this->redirect($this->relativeUrl($url), navigate: true);
        }
    }

    /**
     * Notifications created under an older APP_URL may store an absolute URL
     * with the wrong host. Keep only the path so navigation stays on the
     * current host.
     */
    protected function relativeUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return $url;
        }

        $query = parse_url($url, PHP_URL_QUERY);
        $fragment = parse_url($url, PHP_URL_FRAGMENT);

        return $path
            . (is_string($query) ? '?'.$query : '')
            . (is_string($fragment) ? '#'.$fragment : '');
    }

    public function markAllAsRead(): void
    {
        Auth::user()?->unreadNotifications->markAsRead();
        unset($this->unreadCount, $this->notifications);
    }

    public function clearAll(): void
    {
        Auth::user()?->notifications()->delete();
        unset($this->unreadCount, $this->notifications);
    }

    #[On('notification-received')]
    public function onNotificationReceived(): void
    {
        unset($this->unreadCount, $this->notifications);
    }
};