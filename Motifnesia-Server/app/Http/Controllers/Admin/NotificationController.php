<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'filter' => 'nullable|in:all,unread,order,stock,review,return,chat,membership,system',
            'search' => 'nullable|string|max:100',
        ]);
        $filter = $data['filter'] ?? 'all';
        $search = $data['search'] ?? '';
        $inbox = $this->inbox();
        $query = clone $inbox;

        if ($filter === 'unread') {
            $query->where('is_read', false);
        } elseif ($filter === 'membership') {
            $query->where(fn ($query) => $query->where('type', 'like', 'membership_%')
                ->orWhereIn('type', ['member_new_product', 'member_special_promo']));
        } elseif ($filter !== 'all') {
            $query->where('type', $filter);
        }

        if ($search !== '') {
            $query->where(fn ($query) => $query->where('title', 'like', '%'.$search.'%')
                ->orWhere('message', 'like', '%'.$search.'%'));
        }

        return $this->page('admin.pages.notifications', [
            'notifications' => $query->latest()->latest('id')->paginate(20),
            'unreadCount' => (clone $inbox)->where('is_read', false)->count(),
            'todayCount' => (clone $inbox)->whereDate('created_at', today())->count(),
            'totalCount' => $inbox->count(),
            'currentFilter' => $filter,
            'currentSearch' => $search,
            'activePage' => 'notifications',
        ]);
    }

    public function toggleRead(int $id)
    {
        $notification = $this->inbox()->findOrFail($id);
        $notification->update(['is_read' => ! $notification->is_read]);

        return response()->json(['success' => true, 'is_read' => $notification->is_read]);
    }

    public function markAllRead()
    {
        $this->inbox()->where('is_read', false)->update(['is_read' => true]);

        return redirect(FrontendUrl::path('admin.notifications.index'))
            ->with('success', 'Semua notifikasi telah ditandai sebagai sudah dibaca.');
    }

    public function destroy(int $id)
    {
        $this->inbox()->findOrFail($id)->delete();

        return response()->json(['success' => true, 'message' => 'Notifikasi berhasil dihapus.']);
    }

    public function clearRead()
    {
        $this->inbox()->where('is_read', true)->delete();

        return redirect(FrontendUrl::path('admin.notifications.index'))
            ->with('success', 'Semua notifikasi yang sudah dibaca telah dihapus.');
    }

    private function inbox(): Builder
    {
        return Notification::where('user_id', Auth::id());
    }
}
