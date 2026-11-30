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

        $data = is_array($notification->data) ? $notification->data : [];
        $url = $this->destinationFor($data) ?? ($data['url'] ?? null);

        if ($url) {
            $this->redirect($this->relativeUrl($url), navigate: true);
        }
    }

    /**
     * Resolve the exact record a notification refers to. Older notifications
     * only stored a generic list URL, so the payload is the source of truth.
     */
    protected function destinationFor(array $data): ?string
    {
        $kind = $data['kind'] ?? null;

        if ($kind === 'employee.job_assigned' && isset($data['job']['type'], $data['job']['id'])) {
            return $data['job']['type'] === 'roadside'
                ? route('employee.roadside_job_detail', $data['job']['id'], absolute: false)
                : route('employee.appointment_detail', $data['job']['id'], absolute: false);
        }

        if ($kind === 'appointment.booked' && isset($data['appointment_id'])) {
            return $this->ownerListUrl(
                'owner.appointments',
                $data['appointment_number'] ?? null,
                'appointment',
                $data['appointment_id'],
            );
        }

        if ($kind === 'roadside.requested' && isset($data['request_id'])) {
            return $this->ownerListUrl(
                'owner.roadside',
                $data['request_number'] ?? null,
                'roadside',
                $data['request_id'],
            );
        }

        if ($kind === 'roadside.status_changed' && isset($data['request_id'])) {
            return route('customer.map', ['request' => $data['request_id']], absolute: false);
        }

        if (in_array($kind, ['order.placed', 'order.cancelled_by_customer'], true) && isset($data['order_id'])) {
            return $this->ownerListUrl(
                'owner.order_management',
                $data['order_number'] ?? null,
                'order',
                $data['order_id'],
            );
        }

        if ($kind === 'order.status_changed' && isset($data['order_id'])) {
            return route('customer.orders', ['order' => $data['order_id']], absolute: false);
        }

        if (in_array($kind, ['job.accepted', 'owner.job_completed', 'owner.job_cancelled'], true)
            && isset($data['job']['type'], $data['job']['id'])) {
            $isRoadside = $data['job']['type'] === 'roadside';

            return $this->ownerListUrl(
                $isRoadside ? 'owner.roadside' : 'owner.appointments',
                $data['job']['number'] ?? null,
                $isRoadside ? 'roadside' : 'appointment',
                $data['job']['id'],
            );
        }

        return null;
    }

    /**
     * Build a link to a single card on one of the owner list pages.
     */
    protected function ownerListUrl(string $routeName, ?string $search, string $anchor, int $id): string
    {
        $url = route($routeName, array_filter([
            'search' => $search,
            'statusFilter' => 'all',
        ], fn ($value) => $value !== null), absolute: false);

        return $url.'#'.$anchor.'-'.$id;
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