<?php
declare(strict_types=1);

namespace App\Test\TestCase\Contact;

use App\Contact\ContactForm;
use App\Site\SiteLocale;
use PHPUnit\Framework\TestCase;

/**
 * The contact form's server-side rules.
 */
class ContactFormTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function valid(array $changes = []): array
    {
        return $changes + [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'subject' => 'general',
            'message' => 'Hello, I have a question about your app.',
        ];
    }

    public function testAcceptsAValidMessage(): void
    {
        $result = ContactForm::validate($this->valid());
        $this->assertSame([], $result['errors']);
        $this->assertSame('ada@example.com', $result['values']['email']);
    }

    public function testNameIsOptional(): void
    {
        $result = ContactForm::validate($this->valid(['name' => '   ']));
        $this->assertSame([], $result['errors']);
        $this->assertSame('', $result['values']['name']);
    }

    public function testEmailIsRequiredAndChecked(): void
    {
        $this->assertArrayHasKey('email', ContactForm::validate($this->valid(['email' => '']))['errors']);
        foreach (['not-an-address', 'a@b', 'ada@example.com, bob@example.com', "ada@example.com\nBcc: x@example.com"] as $bad) {
            $this->assertArrayHasKey('email', ContactForm::validate($this->valid(['email' => $bad]))['errors'], $bad);
        }
        $long = str_repeat('a', 250) . '@example.com';
        $this->assertArrayHasKey('email', ContactForm::validate($this->valid(['email' => $long]))['errors']);
    }

    public function testSubjectMustBeOneOfTheChoices(): void
    {
        $this->assertSame([], ContactForm::validate($this->valid(['subject' => 'privacy']))['errors']);
        $result = ContactForm::validate($this->valid(['subject' => 'sales']));
        $this->assertArrayHasKey('subject', $result['errors']);
        $this->assertSame('', $result['values']['subject']);
        $this->assertArrayHasKey('subject', ContactForm::validate($this->valid(['subject' => ['general']]))['errors']);
    }

    public function testErrorsAreInThePagesLanguage(): void
    {
        $errors = SiteLocale::in('fr', fn(): array => ContactForm::validate($this->valid(['email' => '', 'message' => 'Allo']))['errors']);
        $this->assertSame('Indiquez votre adresse courriel pour que nous puissions vous répondre.', $errors['email']);
        $this->assertSame("Votre message est trop court\u{a0}: au moins 10 caractères.", $errors['message']);
        // What the form offers is what it accepts, and what the owner reads stays in English.
        $this->assertSame(array_keys(ContactForm::SUBJECTS), array_keys(ContactForm::subjects()));
        $this->assertSame(ContactForm::SUBJECTS, ContactForm::subjects());
    }

    public function testMessageLength(): void
    {
        $this->assertArrayHasKey('message', ContactForm::validate($this->valid(['message' => '']))['errors']);
        $this->assertArrayHasKey('message', ContactForm::validate($this->valid(['message' => 'Too short']))['errors']);
        $this->assertSame([], ContactForm::validate($this->valid(['message' => str_repeat('é', ContactForm::MESSAGE_MAX)]))['errors']);
        $this->assertArrayHasKey(
            'message',
            ContactForm::validate($this->valid(['message' => str_repeat('a', ContactForm::MESSAGE_MAX + 1)]))['errors'],
        );
        $this->assertArrayHasKey(
            'name',
            ContactForm::validate($this->valid(['name' => str_repeat('a', ContactForm::NAME_MAX + 1)]))['errors'],
        );
    }

    public function testCleansControlCharactersAndLineBreaks(): void
    {
        $result = ContactForm::validate($this->valid([
            'name' => "Ada\r\nBcc: someone\t Lovelace",
            'message' => "Line one\r\nLine two\x07\x00\rLine three",
        ]));
        $this->assertSame([], $result['errors']);
        $this->assertSame('Ada Bcc: someone Lovelace', $result['values']['name']);
        $this->assertSame("Line one\nLine two\nLine three", $result['values']['message']);
    }

    public function testRejectsInvalidUtf8AndNonStrings(): void
    {
        $this->assertArrayHasKey('message', ContactForm::validate($this->valid(['message' => "Bad \xC3\x28 bytes here"]))['errors']);
        $result = ContactForm::validate($this->valid(['email' => ['ada@example.com']]));
        $this->assertArrayHasKey('email', $result['errors']);
    }

    public function testHtmlIsKeptAsText(): void
    {
        $result = ContactForm::validate($this->valid(['message' => '<script>alert(1)</script> is my question']));
        $this->assertSame([], $result['errors']);
        $this->assertSame('<script>alert(1)</script> is my question', $result['values']['message'], 'stored as typed, escaped on output');
    }
}
