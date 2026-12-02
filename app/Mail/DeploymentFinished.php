<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Deployment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DeploymentFinished extends Mailable
{
    public function __construct(public Deployment $deployment) {}

    public function envelope(): Envelope
    {
        $project = $this->deployment->project;

        return new Envelope(
            subject: sprintf(
                'Deployment of %s #%d finished: %s',
                $project->name,
                $this->deployment->number,
                $this->deployment->statusText(),
            ),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.notification',
            with: [
                'project' => $this->deployment->project,
                'deployment' => $this->deployment,
            ],
        );
    }
}
