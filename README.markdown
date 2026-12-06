#elibriPHP

This is a library for accessing [elibri API](https://www.elibri.com.pl/doc/api) Elibri is a tool for polish publishers, allowing them to manage their book metadata. 

the elibri API allows accessing the stream of bookdata in ONIX 3.0 format. More info and changelog [here](https://elibri.github.io/elibriPHP/)

This library is released under the MIT license.

## Installation

    composer require elibri/elibri_onix_client

or without Composer:

    require_once 'elibriPHP.php';

## ONIX parser specification

The parser follows the [ONIX parser specification](https://github.com/elibri/onix-parser-spec) and passes all of its cases.
The objects keep their own field names and types; `ElibriOnixMessage::to_spec_array()` and `to_spec_json()` return a
message in exactly the shape the specification describes:

    $message = ElibriOnixMessage::parse($xml);
    $json = $message->to_spec_json();

`bin/onix-parse message.xml` prints the same JSON, so the specification's own runner can check the library:

    tools/check.py parser -- php /path/to/elibriPHP/bin/onix-parse

A copy of the cases lives in `tests/onix_parser_fixtures` and runs with the test suite. Refresh it with
`tools/sync_fixtures.sh` when the specification changes.

## Running tests

    composer install
    composer test
