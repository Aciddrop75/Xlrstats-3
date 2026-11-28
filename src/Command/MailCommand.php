<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Cake\Mailer\Mailer;
use Cake\Mailer\TransportFactory;
use Throwable;

/**
 * Check the e-mail settings of the site (registration and password reset e-mails).
 *
 *   bin/cake mail                        show the settings that are in use (the password is never shown)
 *   bin/cake mail test you@example.com   send a test e-mail and say what is wrong when it fails
 *
 * Run it as the user of the web server (for example `sudo -u www-data bin/cake mail test you@example.com`), so it
 * reads the same files and meets the same permissions as the web site. The settings are in config/app_local.php
 * ('EmailTransport' and 'Email'), see INSTALL.md section 6.
 */
class MailCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'mail';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Show the e-mail settings and send a test e-mail.';
    }

    /**
     * @inheritDoc
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return parent::buildOptionParser($parser)
            ->setDescription('Actions: status (default), test <address>.')
            ->addArgument('action', ['help' => 'status or test', 'required' => false])
            ->addArgument('to', ['help' => 'test: the address that receives the test e-mail', 'required' => false]);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $action = (string)($args->getArgument('action') ?? 'status');
        if ($action === 'status') {
            $this->status($io);

            return self::CODE_SUCCESS;
        }
        if ($action === 'test') {
            return $this->test($io, trim((string)$args->getArgument('to')));
        }
        $io->err('Unknown action "' . $action . '". Use: status or test <address>.');

        return self::CODE_ERROR;
    }

    /**
     * @param \Cake\Console\ConsoleIo $io Console
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: list<string>} transport, profile, warnings
     */
    private function settings(ConsoleIo $io): array
    {
        // the bootstrap moves the 'Email' settings out of Configure into the mailer profiles
        $profile = (array)(Mailer::getConfig('default') ?? Configure::read('Email.default'));
        $name = (string)($profile['transport'] ?? 'default');
        $transport = (array)(TransportFactory::getConfig($name) ?? []);
        $warnings = [];
        $class = (string)($transport['className'] ?? '');
        $isSmtp = $class === 'Smtp' || str_ends_with($class, 'SmtpTransport');
        if (!$isSmtp) {
            $sendmail = is_file('/usr/sbin/sendmail') || is_file('/usr/lib/sendmail');
            $warnings[] = 'No SMTP server is set: the site hands the e-mail to the mail program of this machine'
                . ($sendmail ? '.' : ', and this machine has none ("sendmail: not found"). Set an SMTP transport (INSTALL.md section 6).')
                . ' Mail sent this way is often marked as spam.';
        } else {
            $host = (string)($transport['host'] ?? '');
            if (in_array($host, ['', 'localhost', '127.0.0.1'], true) && empty($transport['tls'])) {
                $warnings[] = 'The host is this machine: fine for a local mail server, but then nothing checks a certificate.';
            }
            if (!empty($transport['username']) && empty($transport['tls']) && !str_starts_with($host, 'ssl://')) {
                $warnings[] = 'A user name is set, but neither "tls" => true (port 587) nor a host "ssl://..." (port 465) is: the password would travel unencrypted, and most servers refuse it.';
            }
            if (($transport['ssl_verify_peer'] ?? true) === false || !empty($transport['ssl_allow_self_signed'])) {
                $warnings[] = 'The certificate of the mail server is NOT checked (ssl_verify_peer false / ssl_allow_self_signed). Better: a real certificate, or "ssl_cafile" => the path of your own certificate.';
            }
        }
        $from = $profile['from'] ?? null;
        $fromAddress = is_array($from) ? (string)array_key_first($from) : (string)$from;
        if ($fromAddress === '' || str_ends_with($fromAddress, '@xlrstats.com') || str_ends_with($fromAddress, '@example.com')) {
            $warnings[] = 'The sender address "' . $fromAddress . '" is the example one. Set \'Email\' => [\'default\' => [\'from\' => [\'noreply@your-domain\' => \'Your site\']]] to an address of YOUR domain, or receiving servers will reject the e-mails.';
        }

        return [$transport, $profile, $warnings];
    }

    /**
     * @param \Cake\Console\ConsoleIo $io Console
     * @return void
     */
    private function status(ConsoleIo $io): void
    {
        [$transport, $profile, $warnings] = $this->settings($io);
        $from = $profile['from'] ?? '';
        $io->out('Transport : ' . (string)($transport['className'] ?? '(none)'));
        if (isset($transport['host'])) {
            $io->out('Host      : ' . (string)$transport['host'] . ':' . (string)($transport['port'] ?? 25));
            $io->out('STARTTLS  : ' . (!empty($transport['tls']) ? 'yes' : 'no'));
            $io->out('User name : ' . ((string)($transport['username'] ?? '') !== '' ? (string)$transport['username'] : '(none)'));
            $io->out('Password  : ' . ((string)($transport['password'] ?? '') !== '' ? '(set)' : '(none)'));
        }
        $io->out('From      : ' . (is_array($from) ? (string)array_key_first($from) : (string)$from));
        foreach ($warnings as $warning) {
            $io->warning($warning);
        }
        $io->out('Send a test e-mail with: bin/cake mail test you@example.com');
    }

    /**
     * @param \Cake\Console\ConsoleIo $io Console
     * @param string $to Address
     * @return int
     */
    private function test(ConsoleIo $io, string $to): int
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $io->err('Give the address that should receive the test e-mail, for example: bin/cake mail test you@example.com');

            return self::CODE_ERROR;
        }
        $this->status($io);
        $io->out('');
        $io->out('Sending the test e-mail to ' . $to . ' ...');
        try {
            $mailer = new Mailer('default');
            $mailer->setTo($to)
                ->setSubject('XLRstats test e-mail')
                ->setEmailFormat('text')
                ->deliver("This is a test e-mail from your XLRstats site.\nIf you can read it, the e-mail settings work.\n");
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $io->err('FAILED: ' . $message);
            $io->out($this->hint($message));
            $io->out('The same error is written to logs/error.log when a visitor registers or asks for a new password.');

            return self::CODE_ERROR;
        }
        $io->success('The mail server accepted the e-mail. Check the inbox (and the spam folder) of ' . $to . '.');
        $io->out('"Accepted" means the server took it; whether it arrives depends on SPF/DKIM/DMARC of your domain (INSTALL.md section 6).');

        return self::CODE_SUCCESS;
    }

    /**
     * @param string $message Error text
     * @return string What to check
     */
    private function hint(string $message): string
    {
        $m = strtolower($message);

        return match (true) {
            str_contains($m, 'connection refused') => 'Hint: nothing listens on that host and port. Check "host" and "port" (587 with "tls" => true, or 465 with a host "ssl://..."), that the mail server runs, and that the firewall of the mail server and of this machine allows the port.',
            str_contains($m, 'timed out'), str_contains($m, 'unable to connect') => 'Hint: the mail server cannot be reached. Check the host name (DNS), the port and the firewalls. Many hosting providers block outgoing port 25; use 587.',
            str_contains($m, 'certificate verify failed'), str_contains($m, 'did not accept the connection or trying to connect to non tls') => 'Hint: either the certificate of the mail server is not trusted or its name does not match "host" (use the name written in the certificate, for example mail.your-domain, not an IP address), or the port does not speak STARTTLS (port 465 needs a host "ssl://mail.your-domain" and no "tls"). For a certificate of your own add \'ssl_cafile\' => \'/path/to/certificate.pem\'.',
            str_contains($m, 'starttls') => 'Hint: the server wants encryption first. Add \'tls\' => true (port 587), or use port 465 with a host "ssl://...".',
            str_contains($m, '535'), str_contains($m, 'authentication'), str_contains($m, '530') => 'Hint: the login was refused or is missing. Check "username" (often the full address, user@your-domain) and "password"; the user must exist on the mail server.',
            str_contains($m, '550'), str_contains($m, '553'), str_contains($m, '554'), str_contains($m, 'relay') => 'Hint: the server refused the sender or the receiver. The sender address ("from" in config/app_local.php) must belong to a domain the mail server accepts for this user, and relaying must be allowed for logged-in users.',
            str_contains($m, 'sendmail'), str_contains($m, 'not found') => 'Hint: this machine has no mail program. Set an SMTP transport (INSTALL.md section 6) or install one (sudo apt install postfix).',
            default => 'Hint: see INSTALL.md section 6 (E-mail).',
        };
    }
}
