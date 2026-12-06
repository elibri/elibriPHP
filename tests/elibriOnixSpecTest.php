<?php

require_once(dirname(__FILE__) . '/../elibriPHP.php');
use PHPUnit\Framework\TestCase;

//! Zgodność ze specyfikacją parsera ONIX (https://github.com/elibri/onix-parser-spec).
//! Przypadki testowe w tests/onix_parser_fixtures są kopią katalogu onix_parser_fixtures - patrz tools/sync_fixtures.sh
class ElibriOnixSpecTest extends TestCase {

  private static function fixtures() {
    return dirname(__FILE__) . "/onix_parser_fixtures";
  }

  public function cases() {
    $cases = array();
    foreach (glob(self::fixtures() . "/cases/*", GLOB_ONLYDIR) as $dir) {
      $cases[basename($dir)] = array($dir);
    }
    return $cases;
  }

  /** @dataProvider cases */
  public function test_spec_output($dir) {
    $expected = json_decode(file_get_contents($dir . "/expected.json"))->message;
    $message = ElibriOnixMessage::parse(file_get_contents($dir . "/onix.xml"));
    $actual = json_decode($message->to_spec_json());

    $differences = array();
    self::compare($expected, $actual, '$', $differences);
    $this->assertEquals(array(), $differences);
  }

  public function test_all_cases_are_present() {
    $index = json_decode(file_get_contents(self::fixtures() . "/cases.json"));
    $this->assertGreaterThan(100, count($index));
    $this->assertEquals(count($index), count($this->cases()));
  }

  //! słowniki biblioteki zawierają te same nazwy, co listy kodów specyfikacji
  public function test_code_lists() {
    $lists = json_decode(file_get_contents(self::fixtures() . "/code_lists.json"), true);
    foreach ($lists as $list => $codes) {
      $class = "ElibriDict" . $list;
      $this->assertTrue(class_exists($class), $class);
      foreach ($codes as $code => $names) {
        $atom = $class::byCode((string) $code);
        $this->assertNotNull($atom, "$class $code");
        $this->assertSame($names["const_name"], $atom->const_name, "$class $code");
        $this->assertSame($names["name"], $atom->name["pl"], "$class $code");
      }
    }
  }

  //! produkt z przypadku testowego specyfikacji, jako obiekt biblioteki
  private function product($case) {
    $message = ElibriOnixMessage::parse(file_get_contents(self::fixtures() . "/cases/$case/onix.xml"));
    return $message->products[0];
  }

  private function warsaw($date) {
    return new DateTime($date, new DateTimeZone("Europe/Warsaw"));
  }

  //! typy dotychczasowych pól nie zmieniają się - typy ze specyfikacji są tylko w to_spec_array()
  public function test_existing_fields_keep_their_types() {
    $message = ElibriOnixMessage::parse(file_get_contents(self::fixtures() . "/cases/ebook/onix.xml"));
    $product = $message->products[0];

    $this->assertSame("448", $product->number_of_pages);
    $this->assertSame("515806", $product->contributors[0]->id);
    $this->assertSame(1, $product->supply_details[0]->prices[0]->tax_type);
    $this->assertSame("366961", $product->excerpt_infos[0]->id);
    $this->assertInstanceOf(DateTime::class, $product->premiere);
    $this->assertSame(array(array("Morally Gray", "1")), $product->series);

    $spec = $message->to_spec_array();
    $this->assertSame("3.1", $spec["release"]);
    $this->assertSame(448, $spec["products"][0]["number_of_pages"]);
    $this->assertSame(515806, $spec["products"][0]["contributors"][0]["id"]);
    $this->assertSame("01", $spec["products"][0]["supply_details"][0]["prices"][0]["tax_type"]);
    $this->assertSame(array(array("name" => "Morally Gray", "number_within_series" => "1")), $spec["products"][0]["series"]);
  }

  public function test_new_fields() {
    $message = ElibriOnixMessage::parse(file_get_contents(self::fixtures() . "/cases/ebook/onix.xml"));
    $this->assertEquals("3.1", $message->release);

    $product = $message->products[0];
    $this->assertEquals("EA", $product->onix_product_form);
    $this->assertSame(322, $product->imprint_id);
    $this->assertEquals("1.6", $product->thema_version);
    $this->assertEquals(array("WATERMARK"), $product->technical_protections);
    $this->assertEquals("05", $product->supply_details[0]->prices[0]->qualifier);
    $this->assertEquals("PL6762445293", $product->supply_details[0]->supplier->vat_id);
    $this->assertEquals("PUB_TO_RET", $product->supply_details[0]->supplier->role_name);
    $this->assertEquals("sprzedaż wydawnictwa do detalu", $product->supply_details[0]->supplier->role_description);
    $this->assertEquals("119c3a871ef1e47860f5f9f7b40d3122", $product->front_cover->md5);
    $this->assertSame(660092, $product->front_cover->file_size);

    $this->assertEquals("BB", $this->product("printed-book")->onix_product_form);
    $this->assertEquals("BA", $this->product("printed-book")->product_form);
    $this->assertSame(700000, $this->product("map")->map_scale);
    $this->assertSame(500000, $this->product("publishing-sheets")->number_of_characters);
    $this->assertEquals("https://doi.org/10.31338/uw.9788323554943", $this->product("doi")->doi);
    $this->assertTrue($this->product("no-contributor")->no_contributor);
    $this->assertFalse($product->no_contributor);
    $this->assertEquals(array("WATERMARK", "LCP"), $this->product("lcp-protection")->technical_protections);
    $this->assertEquals("WATERMARK", $this->product("lcp-protection")->technical_protection);

    $finishing = $this->product("finishing-and-packaging");
    $this->assertEquals(array("folia / złocenie na okładce (hot-stamping)", "okładka soft-touch"), $finishing->finishing_name_descriptions);
    $this->assertEquals("folia termokurczliwa", $finishing->product_packaging_name_description);

    $categories = $this->product("example-categories")->publisher_categories;
    $this->assertEquals(2, count($categories));
    $this->assertEquals("1", $categories[0]->code);
    $this->assertEquals("Beletrystyka: Horror", $categories[0]->heading_text);

    $this->assertStringStartsWith("plansza, 55 kart", $this->product("board-game")->list_of_contents->text);
    $this->assertStringStartsWith("<p>Seria o miłości", $this->product("short-collection-description")->short_collection_description->text);

    $voices = array_values(array_filter($this->product("ai-voice-male-with-name")->contributors, function ($c) { return $c->ai_generated_voice; }));
    $this->assertEquals("Głos syntetyzowany - męski", $voices[0]->ai_voice_description);
    $this->assertNull($product->contributors[0]->ai_voice_description);
  }

  public function test_distribution_start() {
    $product = $this->product("preorder-book");
    $this->assertEquals($this->warsaw("2026-11-10"), $product->distribution_start);
    $this->assertSame("2026-11-10", $product->to_spec_array()["distribution_start"]);
    $this->assertNull($this->product("ebook")->distribution_start);
  }

  public function test_open_access_book() {
    $product = $this->product("open-access-book");

    $this->assertEquals("Creative Commons Uznanie autorstwa 4.0 (CC BY 4.0)", $product->epub_license->name);
    $this->assertEquals("https://creativecommons.org/licenses/by/4.0/deed.pl", $product->epub_license->link);
    $this->assertNotNull($product->open_access_statement);
    $this->assertStringStartsWith("https://www.wuw.pl/", $product->publisher_website);

    //bezpłatna książka nie ma ceny
    $this->assertEquals("01", $product->supply_details[0]->unpriced_item_type);
    $this->assertSame(array(), $product->supply_details[0]->prices);
    $this->assertNull($product->cover_price);
  }

  //! e-book dostępny tylko w jednej sieci: sieć jest wskazana identyfikatorem, a wyłączność nie ma daty końca
  public function test_exclusive_retailer_without_end_date() {
    $product = $this->product("ebook-exclusive-retailer");

    $this->assertTrue($product->sales_restrictions);
    $this->assertNull($product->sales_restrictions_info->outlet_name);
    $this->assertNull($product->sales_restrictions_info->end_date);
    $this->assertEquals("03", $product->sales_restrictions_info->outlet_identifier->type);
    $this->assertEquals("EMP", $product->sales_restrictions_info->outlet_identifier->value);
    $this->assertEquals($this->warsaw("2026-10-02"), $product->premiere);

    //wyłączność z datą końca przesuwa premierę
    $product = $this->product("printed-book-exclusive-retailer");
    $this->assertEquals("20261016", $product->publishing_date->date);
    $this->assertEquals($this->warsaw("2026-12-31"), $product->premiere);
  }

  //! w ONIX-ie 3.0 SalesRestriction jest bezpośrednio w PublishingDetail, w 3.1 w SalesRights
  public function test_sales_restriction_in_onix_30_position() {
    $message = ElibriOnixMessage::parse('<ONIXMessage release="3.0"><Product><PublishingDetail>
      <PublishingDate><PublishingDateRole>01</PublishingDateRole><Date dateformat="00">20120701</Date></PublishingDate>
      <SalesRestriction><SalesRestrictionType>04</SalesRestrictionType><SalesOutlet><SalesOutletName>Empik</SalesOutletName></SalesOutlet><EndDate>20120722</EndDate></SalesRestriction>
    </PublishingDetail></Product></ONIXMessage>');
    $product = $message->products[0];
    $this->assertTrue($product->sales_restrictions);
    $this->assertEquals("Empik", $product->sales_restrictions_info->outlet_name);
    $this->assertEquals($this->warsaw("2012-07-22"), $product->premiere);
  }

  //! plik mobi ma kod E116, niezależnie od tego, czy ONIX zawiera E127 (tak wysyła Elibri), czy E116
  public function test_mobi_file() {
    foreach (array("example-epub-details", "example-mobi-as-e116") as $case) {
      $product = $this->product($case);
      $this->assertEquals(array("E101", ElibriDictProductFormDetail::AMAZON_KINDLE), $product->product_form_details, $case);
      $this->assertEquals(array("EPUB", "MOBI"), $product->digital_formats, $case);
    }
  }

  public function test_master_file_in_zip() {
    $this->assertEquals("mp3_in_zip", $this->product("audiobook")->file_infos[0]->file_type);
  }

  public function test_related_product_identifiers_do_not_leak() {
    $product = $this->product("preorder-book");
    $this->assertEquals(array(), $product->proprietary_identifiers);
    $this->assertEquals(array("7d6c25db7d0624eac69b"), $product->alternative_format_record_references);
    $this->assertEquals("7d6c25db7d0624eac69b", $product->related_products[0]->identifiers[0]->value);
  }

  public function test_title_in_two_languages() {
    $product = $this->product("english-title");
    $this->assertEquals("Dokąd wędrują kamyki", $product->title);
    $this->assertEquals("Dokąd wędrują kamyki", $product->full_title);
    $this->assertEquals("Where Do Pebbles Go", $product->title_eng);

    $this->assertStringStartsWith("<p>A dark romance", $this->product("english-description")->description->text_eng);
    $this->assertNull($this->product("ebook")->description->text_eng);
  }

  public function test_keywords() {
    $this->assertEquals(array("adventure", "cat", "przygoda", "kot", "rodzina"), $this->product("english-keywords")->keywords);
    $this->assertContains("przebudzenie", $this->product("printed-book")->keywords);
  }

  public function test_text_values_are_trimmed() {
    $this->assertEquals("+48600262100", $this->product("audiobook")->safety_contact->phone);
  }

  public function test_excerpt_on_another_server_has_no_id() {
    $excerpts = $this->product("excerpt-link-without-id")->excerpt_infos;
    $this->assertNull($excerpts[0]->id);
    $this->assertEquals("366960", $excerpts[1]->id);
  }

  public function test_alternative_names_of_organisation() {
    $subjects = $this->product("names-as-subject")->names_as_subject;
    $this->assertEquals("Central Intelligence Agency", $subjects[0]->corporate_name);
    $this->assertEquals(array("CIA"), $subjects[0]->alternative_names);
  }

  public function test_from_language_for_every_role() {
    $message = ElibriOnixMessage::parse('<ONIXMessage release="3.1"><Product><DescriptiveDetail>
      <Contributor><SequenceNumber>1</SequenceNumber><ContributorRole>A01</ContributorRole><FromLanguage>eng</FromLanguage><PersonName>Jan Kowalski</PersonName></Contributor>
    </DescriptiveDetail></Product></ONIXMessage>');
    $this->assertEquals("AUTHOR", $message->products[0]->contributors[0]->role_name);
    $this->assertEquals("eng", $message->products[0]->contributors[0]->from_language);
  }

  //! numer tomu zapisany przy tytule produktu jest numerem w cyklu, a w serii wtedy, gdy tylko tam brakuje numeru
  //! albo gdy seria nazywa się tak samo, jak cykl
  public function test_volume_number_written_with_product_title() {
    $product = $this->product("cycle-part-in-product-level-element");
    $this->assertEquals("Bez tabu", $product->collection_title);
    $this->assertEquals("3", $product->collection_part_number);
    $this->assertEquals("3", $product->collection_part);
    $this->assertEquals(array(array("Joanna Concejo", "8")), $product->series);
    $this->assertEquals("Bez tabu (#3). Dokąd wędrują kamyki", $product->full_title);

    $this->assertEquals(array(array("Joanna Concejo", "8")), $this->product("series-part-in-product-level-element")->series);
    $this->assertEquals(array(array("Joanna Concejo", "8")), $this->product("series-part-in-product-title")->series);

    $product = $this->product("part-in-product-title-with-cycle-and-two-series");
    $this->assertEquals("1", $product->collection_part_number);
    $this->assertEquals(array(array("Morally Gray", "1"), array("Dziedzic podziemia", NULL)), $product->series);

    $product = $this->product("part-in-product-title-with-cycle-and-other-series");
    $this->assertEquals("8", $product->collection_part_number);
    $this->assertEquals(array(array("Joanna Concejo", NULL)), $product->series);

    $product = $this->product("part-in-product-title-with-two-series");
    $this->assertNull($product->collection_part_number);
    $this->assertEquals(array(array("Joanna Concejo", NULL), array("BabyLit®", NULL)), $product->series);
  }

  public function test_current_price_until() {
    $product = $this->product("future-price");
    $this->assertEquals($this->warsaw("2026-10-31"), $product->current_price_until);
    $this->assertEquals($product->current_price_until, $product->currrent_price_until);
    $this->assertEquals($this->warsaw("2026-11-01"), $product->future_price_from);
  }

  //! okładka i fragmenty e-booka zostają w $supporting_resources, w wyniku zgodnym ze specyfikacją mają własne pola
  public function test_supporting_resources_in_spec_output() {
    $product = $this->product("ebook");
    $spec = $product->to_spec_array();

    $this->assertContains($product->front_cover, $product->supporting_resources);
    $this->assertGreaterThan(count($spec["supporting_resources"]), count($product->supporting_resources));
    foreach ($spec["supporting_resources"] as $resource) {
      $this->assertNotEquals(ElibriDictResourceContentType::FRONT_COVER, $resource["content_type"]);
      $this->assertNotEquals(ElibriDictResourceContentType::SAMPLE_CONTENT, $resource["content_type"]);
    }
    $this->assertEquals($product->front_cover->link, $spec["front_cover"]["link"]);
  }

  //! Porównanie jak w tools/check.py specyfikacji: klucze obiektów jako zbiory, tablice w kolejności,
  //! liczby co do wartości (39.9 == 39.90), poza tym typy muszą się zgadzać ("448" to nie 448).
  private static function compare($expected, $actual, $path, &$differences) {
    if (is_object($expected) && is_object($actual)) {
      foreach ($expected as $key => $value) {
        if (!property_exists($actual, $key)) {
          $differences[] = "$path.$key: brak pola";
        } else {
          self::compare($value, $actual->$key, "$path.$key", $differences);
        }
      }
      foreach ($actual as $key => $value) {
        if (!property_exists($expected, $key)) $differences[] = "$path.$key: pole spoza specyfikacji";
      }
    } else if (is_array($expected) && is_array($actual)) {
      if (count($expected) != count($actual)) {
        $differences[] = "$path: oczekiwano " . count($expected) . " elementów, jest " . count($actual);
        return;
      }
      foreach ($expected as $i => $value) {
        self::compare($value, $actual[$i], $path . "[$i]", $differences);
      }
    } else {
      $numbers = (is_int($expected) || is_float($expected)) && (is_int($actual) || is_float($actual));
      if ($numbers ? $expected != $actual : $expected !== $actual) {
        $differences[] = "$path: oczekiwano " . json_encode($expected, JSON_UNESCAPED_UNICODE) . ", jest " . json_encode($actual, JSON_UNESCAPED_UNICODE);
      }
    }
  }
}
