<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * Mail settings used for deployment notifications.
 *
 * Stored in the "settings" table (type "mail"). The SMTP password is stored
 * encrypted with the application key; values written by older versions in
 * plain text are still read.
 */
final class MailSettings
{
    public const string TYPE = 'mail';

    public const array DRIVERS = [
        'smtp' => 'SMTP',
        'sendmail' => 'Sendmail',
        'log' => 'Log (no e-mail is sent)',
    ];

    public const array ENCRYPTIONS = [
        'tls' => 'TLS (STARTTLS)',
        'ssl' => 'SSL (SMTPS)',
    ];

    /** Allowed characters for the sendmail command: a path plus simple flags. */
    public const string SENDMAIL_PATH_PATTERN = '/^\/[A-Za-z0-9_\/.\- ]*$/';

    public function __construct(
        public string $driver = 'smtp',
        public ?string $fromAddress = null,
        public ?string $fromName = 'Webloyer',
        public ?string $smtpHost = null,
        public ?int $smtpPort = 587,
        public ?string $smtpEncryption = 'tls',
        public ?string $smtpUsername = null,
        public ?string $smtpPassword = null,
        public ?string $sendmailPath = null,
    ) {}

    public static function load(): self
    {
        $values = Setting::valuesFor(self::TYPE);
        if ($values === []) {
            return new self;
        }

        $from = is_array($values['from'] ?? null) ? $values['from'] : [];
        $driver = (string) ($values['driver'] ?? 'smtp');
        // The PHP "mail" transport no longer exists, sendmail is its replacement.
        if ($driver === 'mail') {
            $driver = 'sendmail';
        }

        $password = null;
        if (! empty($values['smtp_password_encrypted'])) {
            try {
                $password = Crypt::decryptString($values['smtp_password_encrypted']);
            } catch (DecryptException) {
                $password = null;
            }
        } elseif (isset($values['smtp_password'])) {
            $password = (string) $values['smtp_password'];
        }

        return new self(
            driver: $driver,
            fromAddress: $from['address'] ?? null,
            fromName: $from['name'] ?? null,
            smtpHost: $values['smtp_host'] ?? null,
            smtpPort: isset($values['smtp_port']) && $values['smtp_port'] !== '' ? (int) $values['smtp_port'] : null,
            smtpEncryption: $values['smtp_encryption'] ?? null,
            smtpUsername: $values['smtp_username'] ?? null,
            smtpPassword: $password,
            sendmailPath: $values['sendmail_path'] ?? null,
        );
    }

    public function save(): void
    {
        Setting::store(self::TYPE, [
            'driver' => $this->driver,
            'from' => [
                'address' => $this->fromAddress,
                'name' => $this->fromName,
            ],
            'smtp_host' => $this->smtpHost,
            'smtp_port' => $this->smtpPort,
            'smtp_encryption' => $this->smtpEncryption,
            'smtp_username' => $this->smtpUsername,
            'smtp_password_encrypted' => $this->smtpPassword !== null && $this->smtpPassword !== ''
                ? Crypt::encryptString($this->smtpPassword)
                : null,
            'sendmail_path' => $this->sendmailPath,
        ]);
    }

    /**
     * Point the mailer configuration at these settings.
     */
    public function apply(): void
    {
        $mailer = array_key_exists($this->driver, self::DRIVERS) ? $this->driver : 'log';

        $config = [
            'mail.default' => $mailer,
            'mail.mailers.smtp.host' => $this->smtpHost,
            'mail.mailers.smtp.port' => $this->smtpPort,
            'mail.mailers.smtp.scheme' => $this->smtpEncryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.username' => $this->smtpUsername,
            'mail.mailers.smtp.password' => $this->smtpPassword,
        ];
        if ($this->fromAddress) {
            $config['mail.from.address'] = $this->fromAddress;
            $config['mail.from.name'] = $this->fromName;
        }
        if ($this->sendmailPath && preg_match(self::SENDMAIL_PATH_PATTERN, $this->sendmailPath)) {
            $config['mail.mailers.sendmail.path'] = $this->sendmailPath;
        }

        config($config);
        Mail::purge($mailer);
    }

    /**
     * @return array<string, mixed>
     */
    public function toFormData(): array
    {
        return [
            'driver' => $this->driver,
            'from_address' => $this->fromAddress,
            'from_name' => $this->fromName,
            'smtp_host' => $this->smtpHost,
            'smtp_port' => $this->smtpPort,
            'smtp_encryption' => $this->smtpEncryption,
            'smtp_username' => $this->smtpUsername,
            'sendmail_path' => $this->sendmailPath,
        ];
    }
}
