<?php

namespace AppBundle\Component\MediaParser;

/**
 * Configure media_parser.item entries with a parser class and exact HTTPS
 * video page / player hosts, e.g. "hosts: [video.example.org, player.example.org]".
 * Parse the supplied page only. The importer is responsible for all HTTP.
 */
interface MediaPageParser
{
    public function parsePage($url, $body);
}
