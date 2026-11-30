<?php

namespace App\Http\Controllers\Control;

use App\Control\ControlContext;
use App\Models\Control\Admin;
use App\Models\Control\ControlSession;

abstract class Controller extends \App\Http\Controllers\Controller
{
    protected function admin(): Admin
    {
        return ControlContext::admin() ?? abort(401);
    }

    protected function controlSession(): ControlSession
    {
        return ControlContext::session() ?? abort(401);
    }

    /** A passkey answer from the browser: only the fields WebAuthn defines, each a short base64url string. */
    protected function credential(\Illuminate\Http\Request $request): array
    {
        $data = $request->validate([
            'credential' => 'required|array',
            'credential.id' => 'required|string|max:512',
            'credential.type' => 'required|in:public-key',
            'credential.response' => 'required|array',
            'credential.response.clientDataJSON' => 'required|string|max:4096',
            'credential.response.attestationObject' => 'nullable|string|max:16384',
            'credential.response.authenticatorData' => 'nullable|string|max:4096',
            'credential.response.signature' => 'nullable|string|max:1024',
            'credential.response.userHandle' => 'nullable|string|max:256',
        ]);

        return $data['credential'];
    }
}
