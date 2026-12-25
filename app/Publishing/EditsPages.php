<?php

namespace App\Publishing;

/** A website on which we can also improve pages that were not made here. */
interface EditsPages
{
    /** Can this kind of fix work at this address? Looks at the address only. @param  string  $what  snippet, links or images */
    public function supports(string $what, string $url): bool;

    /** Throws when the search title of this address cannot be changed. */
    public function checkSnippet(string $url): void;

    /** @return array{title: string, description: string} what was there */
    public function setSnippet(string $url, string $title, string $description): array;

    /**
     * Change links in the text of a page. $check: only look which edits would work.
     *
     * @param  list<array{from?: string, to: ?string, text?: string}>  $edits
     * @return array{done: list<int>, kept: ?array} the numbers of the edits that did (or would do) something, and what undoLinks() needs
     */
    public function editLinks(string $url, array $edits, bool $check = false): array;

    public function undoLinks(string $url, ?array $kept): void;

    /**
     * Give images without an alternative text one. An image that has a text keeps it.
     *
     * @param  list<array{src: string, alt: string}>  $images
     * @return list<int> the numbers of the images that got (or would get) their text
     */
    public function describeImages(string $url, array $images, bool $check = false): array;

    /** Take exactly these texts away again. */
    public function undoImages(string $url, array $images): void;
}
