<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Project;
use App\Models\ProjectInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ProjectInvitationMail extends Mailable
{
    use Queueable;

    public function __construct(public Project $project, public ProjectInvitation $invitation, public string $acceptUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You have been invited to '.$this->project->name.' on '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.project-invitation');
    }
}
