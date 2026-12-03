<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Enums\VerificationMethod;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Crawler\WebsiteVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VerificationController extends Controller
{
    public function verify(Request $request, Project $project, WebsiteVerifier $verifier): RedirectResponse
    {
        $this->authorize('administer', $project);

        $data = $request->validate(['method' => ['required', Rule::enum(VerificationMethod::class)]]);

        $result = $verifier->verify($project, VerificationMethod::from($data['method']), $request->user());

        return redirect()->to(route('projects.edit', $project).'#verification')
            ->with($result->success ? 'success' : 'error', $result->success ? 'Website verified. You can now run a crawl.' : $result->message);
    }
}
