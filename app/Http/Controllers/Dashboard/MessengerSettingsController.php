<?php

namespace App\Http\Controllers\Dashboard;

use App\Services\AuditLogger;
use App\Services\Messenger\MessengerClient;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Connect a Facebook Page so its Messenger chats come into the Vendra inbox. */
class MessengerSettingsController extends DashboardController
{
    public function show()
    {
        $this->authorizeAbility('settings.manage');

        return view('dashboard.settings.messenger', ['b' => $this->business(), 'enabled' => MessengerClient::enabled()]);
    }

    public function connect(Request $request, MessengerClient $client)
    {
        $this->authorizeAbility('settings.manage');
        abort_unless(MessengerClient::enabled(), 404);
        $data = $request->validate(['token' => 'required|string|min:20|max:1000']);
        $token = preg_replace('/\s+/', '', $data['token']); // pasted tokens often pick up spaces or line breaks
        $b = $this->business();
        // The Page comes from the token itself, so there's no Page ID to look up or mistype.
        $page = $client->page($token);
        if (is_string($page)) {
            throw ValidationException::withMessages(['token' => $page]);
        }
        if (\App\Models\Business::where('messenger_page_id', $page['id'])->where('id', '!=', $b->id)->exists()) {
            throw ValidationException::withMessages(['token' => 'The Page “'.$page['name'].'” is already connected to another business.']);
        }
        $problem = $client->subscribe($page['id'], $token);
        if ($problem === 'not_page') {
            throw ValidationException::withMessages(['token' => 'This is a personal (user) token, not a Page token. In Meta → Messenger API Settings → Generate access tokens, click “Generate” next to your Page and paste that token.']);
        }
        $b->forceFill(['messenger_page_id' => $page['id'], 'messenger_token' => $token])->save();
        AuditLogger::log($b->id, 'messenger.connected', $b, ['page_id' => $page['id'], 'page_name' => $page['name'], 'subscribed' => $problem === null]);

        $status = 'Connected to '.$page['name'].'. New Messenger chats will appear in your inbox.';
        if ($problem !== null) {
            $status = 'Connected to '.$page['name'].', but Facebook didn’t turn on message delivery automatically. In Meta → Messenger API Settings, click “Add subscriptions” next to the Page and tick “messages”.';
        }

        return back()->with('status', $status);
    }

    public function disconnect()
    {
        $this->authorizeAbility('settings.manage');
        $b = $this->business();
        $b->forceFill(['messenger_page_id' => null, 'messenger_token' => null])->save();
        AuditLogger::log($b->id, 'messenger.disconnected', $b);

        return back()->with('status', 'Messenger disconnected. Existing conversations stay in your inbox.');
    }
}
