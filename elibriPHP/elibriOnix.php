<?php

//! @defgroup private Klasy pomocniczne
//! @{
//! Klasy pomocniczne, do których nie będzie bezpośrednio dostępu
//! @}


//! @brief Odczyt XML-a według reguł specyfikacji parsera ONIX (https://github.com/elibri/onix-parser-spec)
//! Elementy są rozpoznawane po nazwie lokalnej (bez przestrzeni nazw), każdy krok ścieżki to bezpośrednie dziecko,
//! a gdy do ścieżki pasuje kilka elementów, liczy się pierwszy. Wartość tekstowa jest pozbawiona białych znaków XML na obu końcach.
//! @ingroup private
class ElibriXml {

  //! białe znaki XML-a: spacja, tabulator, CR, LF
  const WHITESPACE = " \t\r\n";

  //! wszystkie elementy osiągalne ścieżką, np. "SalesRights/Territory/CountriesIncluded"
  public static function nodes($node, $path) {
    $nodes = $node ? array($node) : array();
    foreach (explode("/", $path) as $name) {
      $children = array();
      foreach ($nodes as $parent) {
        foreach ($parent->childNodes as $child) {
          if ($child->nodeType === XML_ELEMENT_NODE && $child->localName === $name) $children[] = $child;
        }
      }
      $nodes = $children;
    }
    return $nodes;
  }

  //! pierwszy element osiągalny ścieżką albo NULL
  public static function node($node, $path) {
    $nodes = self::nodes($node, $path);
    return count($nodes) > 0 ? $nodes[0] : NULL;
  }

  //! wartość tekstowa elementu
  public static function text($node) {
    return trim($node->textContent, self::WHITESPACE);
  }

  //! wartość tekstowa pierwszego elementu osiągalnego ścieżką: NULL, gdy elementu nie ma, "" gdy jest pusty
  public static function value($node, $path) {
    $found = self::node($node, $path);
    return $found ? self::text($found) : NULL;
  }

  //! wartości tekstowe wszystkich elementów osiągalnych ścieżką
  public static function values($node, $path) {
    return array_map(array('ElibriXml', 'text'), self::nodes($node, $path));
  }

  //! pierwszy element osiągalny ścieżką, którego dziecko $key ma wartość $value, np. Measure z MeasureType 01
  public static function select($node, $path, $key, $value) {
    foreach (self::nodes($node, $path) as $found) {
      if (self::value($found, $key) === $value) return $found;
    }
    return NULL;
  }

  //! wartość dziecka $field elementu wybranego przez select()
  public static function selectValue($node, $path, $key, $value, $field) {
    return self::value(self::select($node, $path, $key, $value), $field);
  }

  //! wartość atrybutu albo NULL, gdy atrybutu nie ma
  public static function attribute($node, $name) {
    return ($node && $node->hasAttribute($name)) ? $node->getAttribute($name) : NULL;
  }

  //! liczba zapisana w tekście - int albo float; NULL, gdy tekst nie jest liczbą
  public static function number($text) {
    if (is_int($text) || is_float($text)) return $text;
    if (!is_string($text)) return NULL;
    if (preg_match('/^[+-]?[0-9]+$/', $text)) return intval($text);
    return is_numeric($text) ? floatval($text) : NULL;
  }
}

//! Formatowanie wartości w wyniku zgodnym ze specyfikacją parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
//! @ingroup private
class ElibriSpec {

  //! nazwa stałej dla kodu w słowniku $dict (np. 'ProductFormCode'), NULL jeśli słownik nie zna kodu
  public static function name($dict, $code) {
    $atom = self::atom($dict, $code);
    return $atom ? $atom->const_name : NULL;
  }

  //! polski opis kodu w słowniku $dict, NULL jeśli słownik nie zna kodu
  public static function description($dict, $code) {
    $atom = self::atom($dict, $code);
    return $atom ? $atom->name["pl"] : NULL;
  }

  //! data jako YYYY-MM-DD
  public static function date($date) {
    return ($date instanceof DateTime) ? $date->format('Y-m-d') : NULL;
  }

  //! atrybut datestamp jako YYYY-MM-DDTHH:MM (czas lokalny nadawcy)
  public static function datestamp($date) {
    return ($date instanceof DateTime) ? $date->format('Y-m-d\TH:i') : NULL;
  }

  //! data ostatniej zmiany pliku jako YYYY-MM-DDTHH:MM:00Z
  public static function fileDate($date) {
    if (!($date instanceof DateTime)) return NULL;
    $utc = clone $date;
    $utc->setTimezone(new DateTimeZone("UTC"));
    return $utc->format('Y-m-d\TH:i:00\Z');
  }

  //! id i datestamp obiektu z atrybutów sourcename i datestamp
  public static function annotation($object) {
    return array("id" => ElibriXml::number($object->id), "datestamp" => self::datestamp($object->datestamp));
  }

  //! wynik to_spec_array() obiektu albo NULL
  public static function optional($object) {
    return $object ? $object->to_spec_array() : NULL;
  }

  //! wyniki to_spec_array() listy obiektów
  public static function all($objects) {
    $result = array();
    foreach ($objects as $object) $result[] = $object->to_spec_array();
    return $result;
  }

  //! pozycja słownika $dict (ElibriDictAtom) dla dokładnie tego kodu, NULL jeśli słownik go nie zna
  public static function atom($dict, $code) {
    if ($code === NULL) return NULL;
    $class = "ElibriDict" . $dict;
    $atom = $class::byCode($code);
    //byCode porównuje kody luźno ("1" == "01"), specyfikacja wymaga dokładnego kodu
    return ($atom && $atom->onix_code === (string) $code) ? $atom : NULL;
  }
}

//! Klasa pomocnicza abstrahująca dostęp do struktur xml-a - szuka także wśród dalszych potomków, patrz ElibriXml
//! @ingroup private
class FirstNodeValue {

  public static function get($parentNode, $tagName, $convertToInt=FALSE) {
    $tag = $parentNode->getElementsByTagName($tagName);
    if ($tag->length > 0) {
      if ($convertToInt) {
        return intval($tag->item(0)->nodeValue);
      } else {
        return $tag->item(0)->nodeValue;
      }
    }
  }

  public static function getChild($parentNode, $tagName) {
    foreach ($parentNode->childNodes as $child) {
      if ($child->nodeType === XML_ELEMENT_NODE && $child->nodeName === $tagName) {
        return $child->nodeValue;
      }
    }
  }

}

//! Dane podmiotu odpowiedzialnego za produkt
class ElibriSafetyContact {

   //! nazwa firmy
  public $company_name;

  //! Numer telefon
  public $phone;

  //! Emial
  public $email;

  //! Ulica i numer domu
  public $street;

  //! Miasto
  public $city;

  //! Kod pocztowy
  public $postal_code;

  //! Kod kraju (PL dla Polski)
  public $country_code;

  function __construct($xml_fragment) {
    $this->company_name = ElibriXml::value($xml_fragment, "ProductContactName");
    $this->phone = ElibriXml::value($xml_fragment, "TelephoneNumber");
    $this->email = ElibriXml::value($xml_fragment, "EmailAddress");
    $this->street = ElibriXml::value($xml_fragment, "StreetAddress");
    $this->city = ElibriXml::value($xml_fragment, "LocationName");
    $this->postal_code = ElibriXml::value($xml_fragment, "PostalCode");
    $this->country_code = ElibriXml::value($xml_fragment, "CountryCode");
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array("company_name" => $this->company_name, "phone" => $this->phone, "email" => $this->email, "street" => $this->street,
                 "city" => $this->city, "postal_code" => $this->postal_code, "country_code" => $this->country_code);
  }
}

//! Tworzy DateTime w strefie czasowej Elibri (Europe/Warsaw), niezależnie od ustawień PHP
//! @ingroup private
class ElibriDate {
  public static function create($date) {
    return new DateTime($date, new DateTimeZone("Europe/Warsaw"));
  }

  //! data ONIX-a (YYYYMMDD...) jako DateTime; NULL, gdy tekst nie zaczyna się od poprawnej daty
  public static function fromOnix($date) {
    if (!is_string($date) || !preg_match('/^([0-9]{4})([0-9]{2})([0-9]{2})/', $date, $m)) return NULL;
    if (!checkdate(intval($m[2]), intval($m[3]), intval($m[1]))) return NULL;
    return self::create($m[1] . "-" . $m[2] . "-" . $m[3]);
  }

  //! data i czas ONIX-a (YYYYMMDDTHHMM...) jako DateTime w strefie $timezone; NULL, gdy tekst ma inną postać
  public static function timestampFromOnix($date, $timezone = "Europe/Warsaw") {
    if (!is_string($date) || !preg_match('/^([0-9]{4})([0-9]{2})([0-9]{2})T([0-9]{2})([0-9]{2})/', $date, $m)) return NULL;
    if (!checkdate(intval($m[2]), intval($m[3]), intval($m[1])) || intval($m[4]) > 23 || intval($m[5]) > 59) return NULL;
    return new DateTime($m[1] . "-" . $m[2] . "-" . $m[3] . " " . $m[4] . ":" . $m[5], new DateTimeZone($timezone));
  }
}

//! Odtwarzaj rodzaj okładki na podstawie product form i product from detail
//! @ingroup private
class CoverType {
  public static function determine($product_form, $product_form_details) {
    $product_form_detail = self::bindingDetail($product_form, (array) $product_form_details);
    if ($product_form == "BG") {
      return "skórzana";
    } else if ($product_form == "BP") {
      return "gąbka";
    } else if ($product_form == "BC") {
      if ($product_form_detail == "B504") {
        return "miękka ze skrzydełkami";
      } else if ($product_form_detail == "B412") {
        return "zintegrowana";
      } else {
        return "miękka";
      }
    } else if ($product_form == "BB") {
      if ($product_form_detail == "B501") {
        return "twarda z obwolutą";
      } else if ($product_form_detail == "B415") {
         return "twarda lakierowana";
      } else if ($product_form_detail == "B413") {
         return "plastikowa";
      } else {
         return "twarda";
      }
    }
  }

  //! wybierz kod ProductFormDetail określający oprawę - pozostałe to np. uszlachetnienia
  private static function bindingDetail($product_form, $product_form_details) {
    $binding_codes = array("BC" => array("B504", "B412"), "BB" => array("B501", "B415", "B413"));
    if (isset($binding_codes[$product_form])) {
      foreach ($product_form_details as $code) {
        if (in_array($code, $binding_codes[$product_form])) return $code;
      }
    }
    return NULL;
  }
}

//! Klasa abstrahująca wiadomość ONIX
class ElibriOnixMessage {

  //! Lista zwróconych produktów - ElibriProduct
  public $products = array();

  //! Nagłówek wiadomości - ElibriHeader, NULL jeśli wiadomość nie ma nagłówka
  public $header;

  //! Wersja ONIX-a z atrybutu release elementu ONIXMessage, np. '3.1'
  public $release;

  //! @brief parsuje wiadomość ONIX
  //! @param String $source wiadomość ONIX
  //! @return instancję ElibriOnixMessage
  public static function parse($source) {
    $doc = new DOMDocument();
    $doc->loadXML($source);

    $message = new ElibriOnixMessage();

    $root = $doc->documentElement;
    if (!$root) {
      return $message;
    }
    $message->release = ElibriXml::attribute($root, "release");

    $xheader = ElibriXml::node($root, "Header");
    if ($xheader) {
      $message->header = new ElibriHeader($xheader);
    }

    foreach (ElibriXml::nodes($root, "Product") as $xml_fragment) {
      $message->products[] = new ElibriProduct($xml_fragment);
    }

    return $message;
  }

  //! @brief Wiadomość w kształcie opisanym w specyfikacji parsera ONIX (https://github.com/elibri/onix-parser-spec)
  //! Tablica ma dokładnie te pola i typy, które opisuje specyfikacja (liczby jako liczby, daty jako napisy, kody jako napisy),
  //! niezależnie od typów pól obiektów tej biblioteki. Po zakodowaniu funkcją json_encode (patrz to_spec_json()) wynik
  //! jest identyczny z plikami expected.json specyfikacji.
  //! @return Array z kluczami release, header i products
  public function to_spec_array() {
    return array(
      "release" => $this->release,
      "header" => ElibriSpec::optional($this->header),
      "products" => ElibriSpec::all($this->products),
    );
  }

  //! @brief Wiadomość jako JSON zgodny ze specyfikacją parsera ONIX - patrz to_spec_array()
  //! @return String
  public function to_spec_json() {
    return json_encode($this->to_spec_array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  }

}


//! Informacja o wydawnictwie
class ElibriPublisherInfo {

  //! wewnętrzne Id wydawnictwo w Elibri
  public $publisher_id;

  //! nazwa wydawnictwa
  public $name;

  //! liczba produktów
  public $products_count;

  //! nazwa firmy
  public $company_name;

  //! NIP
  public $nip;

  //! ulica i numer domu
  public $street;

  //! miasto
  public $city;

  //! kod pocztowy
  public $zip_code;

  //! telefon (1)
  public $phone1;

  //! telefon (2)
  public $phone2;

  //! strona www
  public $www;

  //! adres E-mail wydawnictwa
  public $email;


  //! parsowanie xml-a zwróconego przez ElibriAPI::getPublishersList()
  public static function parse($source) {
    $result = new SimpleXMLElement($source);
    $publishers = array();
    foreach ($result->publisher as $v) {
      $publishers[] = new ElibriPublisherInfo($v);
    }
    return $publishers;
  }

  //! kontruktor otrzymujący fragment xml-a
  function __construct($xml_fragment) {
    $this->publisher_id =(string) $xml_fragment["id"];
    $this->name = (string) $xml_fragment["name"];
    $this->company_name = (string) $xml_fragment["company_name"];
    $this->nip = (string) $xml_fragment["nip"];
    $this->street = (string) $xml_fragment["street"];
    $this->city = (string) $xml_fragment["city"];
    $this->zip_code = (string) $xml_fragment["zip_code"];
    $this->phone1 = (string) $xml_fragment["phone1"];
    $this->phone2 = (string) $xml_fragment["phone2"];
    $this->www = (string) $xml_fragment["www"];
    $this->email = (string) $xml_fragment["email"];
    $this->products_count = (string) $xml_fragment->products["count"];
  }
}


//! Klasa abstrahuje informację o jednym produkcie, zwracane przez ElibriAPI::getPublisherProducts
class ElibriPublisherProduct {

  //! Tytuł produktu
  public $title;

  //! RecordReference produktu
  public $record_reference;

  //! Parsuj informację zwracaną przez ElibriAPI::getPublisherProducts
  public static function parse($source) {
    $result = new SimpleXMLElement($source);
    $products = array();
    foreach ($result->products->product as $v) {
      $products[] = new ElibriPublisherProduct($v);
    }
    return $products;
  }

  //! konstruuj obiekt na podstawie danych w xml-u
  function __construct($xml_fragment) {
    $this->title = (string) $xml_fragment["title"];
    $this->record_reference = (string) $xml_fragment["record_reference"];
  }


}

//! Klasa pomocnicza reprezentująca informacja o kolejce
class ElibriQueue {

  //! nazwa kolejki
  public $name;

  //! liczba produktów w kolejce
  public $product_count;

  //! prosty konstruktor
  function __construct($xml_fragment) {
    $this->name = (string) $xml_fragment["name"];
    $this->product_count = (string) $xml_fragment["products_count"];
  }

  //! parsowanie xml-a zwracanego przez API
  public static function parse($source) {
    $xml = new SimpleXMLElement($source);

    $queues = array();
    foreach ($xml->queue as $v) {
      $queues[] = new ElibriQueue($v);
    }

    return $queues;
  }

}
//! Klasa macierzysta dla obiektów, które przechowują informację o id w systemie Elibri i dacie stworzenia/ostatniej aktualizacji
class ElibriAnnotatedObject {
  //! numeryczne ID w systemie Elibri - dotyczy tego konkretnego wpisu, tej wartości nie można używać do kojarzenia autorów
  public $id;

  //! data ostatniej aktualizacji - instanca DateTime
  public $datestamp;

  //! data ostatniej aktualizacji - String w formacie YYYYMMDDTHHMM, np. 20111201T1805 (1.12.2011 18:05)
  public $datestamp_before_type_cast;

  function __construct($xml_fragment) {
    if ($xml_fragment->getAttribute("sourcename")) {
      $source_and_id = explode(":", $xml_fragment->getAttribute("sourcename"), 2);
      if (count($source_and_id) == 2) $this->id = $source_and_id[1];
    }
    $this->datestamp_before_type_cast = $xml_fragment->getAttribute("datestamp");
    $this->datestamp = ElibriDate::timestampFromOnix($this->datestamp_before_type_cast);
  }

}

//! Reprezentacja produktu
class ElibriProduct {

  //! fizyczna forma produktu (kod ONIX) - patrz ElibriDictProductFormCode. Każda książka drukowana ma tu kod 'BA', patrz $onix_product_form
  public $product_form;

  //! fizyczna forma produktu dokładnie tak, jak w ONIX-ie, np. 'BB' (twarda oprawa) albo 'BC' (miękka oprawa)
  public $onix_product_form;

  //! fizyczna forma produktu jako String, np. 'BOOK' - patrz ElibriDictProductFormCode
  public $product_form_name;

  //! informacja, czy produkt jest pakietem. W tej chwili tylko wartość '00' - produkt samodzielny
  public $product_composition;

  //! wysokość - w milimetrach
  public $height;

  //! szerokość - w milimetrach
  public $width;

  //! grubość - w milimetrach
  public $thickness;

  //! waga - w gramach
  public $weight;

  //! EAN produktu - NULL, jeśli taki sam, jak ISBN13 ($isbn13)
  public $ean;

  //! ISBN13 produktu (bez myślników)
  public $isbn13;

  //! ISBN13 produktu (depracated, wartość identyczna z polem isbn13)
  public $isbn13_with_hyphens;

  //! DOI produktu, NULL jeżeli nie istnieje
  public $doi;

  //! ISSN produktu (bez myślników), NULL jeżeli nie istnieje
  public $issn;

  //! ISSN produktu (z myślnikami), NULL jeżeli nie istnieje
  public $issn_with_hyphens;

  //! ilość stron
  public $number_of_pages;

  //! Numer wydania, jako string
  public $edition_statement;

  /** Pierwszy typ wydania (kod ONIX) - patrz ElibriDictEditionType
   *  @deprecated użyj $edition_types - produkt może mieć kilka typów wydania */
  public $edition_type;

  /** Pierwszy typ wydania jako string, np. 'LARGE_TYPE_EDITION'
   *  @deprecated użyj $edition_type_names - produkt może mieć kilka typów wydania */
  public $edition_type_name;

  /** Pierwszy typ wydania opisowo, np. 'edycja z powiększoną czcionką'
   *  @deprecated użyj $edition_type_descriptions - produkt może mieć kilka typów wydania */
  public $edition_type_description;

  //! Wszystkie typy wydania (kody ONIX) - produkt może mieć ich kilka, patrz ElibriDictEditionType
  public $edition_types = array();

  //! Wszystkie typy wydania jako stringi, np. array('LARGE_TYPE_EDITION', 'ILLUSTRATED_EDITION')
  public $edition_type_names = array();

  //! Wszystkie typy wydania opisowo, np. array('edycja z powiększoną czcionką', 'wydanie ilustrowane')
  public $edition_type_descriptions = array();

  //! Liczba ilustracji
  public $number_of_illustrations;


  //! czas trwania nagrania - jeśli jest to audiobook, w minutach
  public $duration;

  //! liczba znaków tekstu (objętość w znakach), jako liczba
  public $number_of_characters;

  //! skala mapy, np. 75000 dla skali 1:75 000
  public $map_scale;

  //! wielkość pliku - w megabajtach
  public $file_size;

  //! nazwa wydawnictwa
  public $publisher_name;

  //! numeryczne ID wydawnictwa w bazie Elibri
  public $publisher_id;

  //! adres strony www wydawnictwa
  public $publisher_website;

  //! miasto publikacji
  public $city_of_publication;

  //! @brief nazwa imprintu, jeśli książka jest wydana pod imprintem
  //! jeśli to pole jest uzupełnione, to proszę tą właśnie nazwę pokazywać jako
  //! nazwę wydawnictwa klientowi końcowemu
  public $imprint_name;

  //! numeryczne ID imprintu w bazie Elibri
  public $imprint_id;

  //! zalecany minimalny wiek czytelnika
  public $reading_age_from;

  //! zalecany maksymalny wiek czytelnika
  public $reading_age_to;

  //! Treść spisu treści, instancja ElibriTextContent
  public $table_of_contents;

  //! Opis książki, instancja ElibriTextContent
  public $description;

  //! Krótki opis, instanca ElibriTextContent
  public $short_description;

  //! Opis serii albo cyklu, instancja ElibriTextContent
  public $short_collection_description;

  //! Zawartość produktu (np. elementy gry planszowej), instancja ElibriTextContent
  public $list_of_contents;

  //! Informacja o otwartym dostępie (open access), instancja ElibriTextContent
  public $open_access_statement;

  //! Lista recenzji - lista instancji ElibriTextContent
  public $reviews = array();

  //! Lista fragmentów - lista instancji ElibriTextContent
  public $excerpts = array();

  //! @brief Lista serii, do których należy produkt, lista dwuelementowych list, gdzie pierwszy element jest nazwą serii, a drugi element numerem w serii (opcjonalnie)
  //! Seria to kolekcja wydawnicza (element Collection), np. lektury szkolne. Numer w serii jest odczytywany także wtedy, gdy ONIX zapisuje go
  //! przy tytule produktu, a nie przy nazwie serii.
  public $series = array();

  //! Lista nazwa serii
  public $series_names = array();

  //! Informacja o okładce - instancja ElibriSupportingResource, patrz również $supporting_resources
  public $front_cover;

  //! Tytuł - String
  public $title;

  //! Podtytuł książki
  public $subtitle;

  //! Tytuł w języku angielskim, jeśli wydawca podał go obok tytułu właściwego
  public $title_eng;

  //! Nazwa cyklu, czyli zbioru powiązanych tomów - cykl jest częścią tytułu (poziom kolekcji w tytule produktu)
  public $collection_title;

  //! Numer tomu w cyklu, jako string. Jest odczytywany także wtedy, gdy ONIX zapisuje go przy tytule produktu, a nie przy nazwie cyklu
  public $collection_part_number;

  /** Numer tomu w cyklu
   *  @deprecated użyj $collection_part_number - pole o tej samej wartości */
  public $collection_part;

  //! Pełen tytuł tytułu
  public $full_title;

  //! tytuł oryginału
  public $original_title;

  //! tytuł handlowy
  public $trade_title;

  //! @brief Informacja o dacie wydania w postaci listy wartości. Może być pusta, albo zawiera tylko rok, albo rok i miesiąc, albo rok, miesiąc i dzień wydania,
  //! w zależności od posiadanych informacji. Uwzględnia datę końca wyłączności, tzn. jeśli produkt jest sprzedawany na wyłączność przez jakiś czas, to
  //! ta data uwzględia ten okres i jest równa końcowi okresu wyłączności
  public $parsed_publishing_date = array();

  //! Data premiery - instancja ElibriPublishingDate. Nie uwzględnia wyłączności sprzedaży
  public $publishing_date;

  //! Jeśli $parsed_publishing_date składa się z trzech elementów (czyli ma informację o dokładnej dacie), to pole $premiere
  //! reprezentuje tą informację w postaci instancji DateTime
  public $premiere;

  //! RecordReference - jednoznaczny identyfikator książki, jedyny, który ma gwarancje niezmienności
  public $record_reference;

  public $notification_type;

  //! w wyjątkowej sytuacji, gdy rekord zostanie wykasowany, w tym polu znajdzie się informacja o przyczynie usunięcia rekordu
  public $deletion_text;

  //! rodzaj okładki, np. twarda
  public $cover_type;

  //! Wszystkie kody ProductFormDetail (oprawa, uszlachetnienia, formaty plików), patrz ElibriDictProductFormDetail
  public $product_form_details = array();

  //! Uszlachetnienia książki drukowanej (kody ONIX), np. barwione brzegi - patrz ElibriDictFinishing
  public $finishings = array();

  //! Uszlachetnienia jako stringi, np. array('DECORATED_PAGE_EDGES', 'RIBBON_MARKER')
  public $finishing_names = array();

  //! Uszlachetnienia opisowo, po polsku - patrz ElibriDictFinishing
  public $finishing_name_descriptions = array();

  //! Opakowanie produktu (kod ONIX), np. etui - patrz ElibriDictProductPackaging, NULL jeśli produkt nie jest opakowany
  public $product_packaging;

  //! Opakowanie produktu jako string, np. 'SLIP_CASED'
  public $product_packaging_name;

  //! Opakowanie produktu opisowo, po polsku - patrz ElibriDictProductPackaging
  public $product_packaging_name_description;

  //! cena okładkowa
  public $cover_price;

  //! do kiedy będzie obowiązywać dotychczasowa cena - instancja DateTime
  public $current_price_until;

  /** do kiedy będzie obowiązywać dotychczasowa cena
   *  @deprecated użyj $current_price_until - pole o tej samej wartości, bez literówki w nazwie */
  public $currrent_price_until;

  //! przyszła, zapowiedziana cena okładkowa
  public $future_cover_price;

  //! od kiedy będzie obowiązywać nowa cena okładkowa
  public $future_price_from;

  //! stawka VAT
  public $vat;

  //! symbol PKWiU
  public $pkwiu;

  //! kod CN
  public $cn_code;

  //kraj produkcji
  public $country_of_manufacture;

  //! flaga bool, czy dla produktu istnieje podgląd
  public $preview_exists;

  //! ilość elementów (puzzle, gry planszowe)
  public $number_of_pieces;

  //! min. ilość graczy - gry planszowe
  public $players_number_from;

  //! max. ilość graczy - gry planszowe
  public $players_number_to;

  //! min. czas gry - gry planszowe
  public $playing_time_from;

  //! max. czas gry - gry planszowe
  public $playing_time_to;


  //! \brief status wydawniczy - wartość String - jedna z: 'announced', 'preorder', 'published', 'out_of_print'
  //! \details
  //! \li 'announced' - informacja o produkcie jest szczątkowa, ale wydawnictwo zdecydowało się ją opublikować. Można taką informację umieścić w dziale zapowiedzi.
  //! \li 'preorder' - dane o rekordzie są kompletne. Jeśli masz zaufanie do wydawcy, to możesz uruchamiać przedsprzedaż
  //! \li 'published' - książka została opublikowana
  //! \li 'out_of_print' - wydawca wyraził przekonanie, że nakład książki jest wyczerpany, choć w dalszym ciągu książka może być dostępna w hurcie
  public $current_state;

  //! Produkty o identycznej treści, ale innej formie fizycznej (lista instancji ElibriRelatedProduct)
  public $related_products = array();

  //! RecordReference tej samej książki w innych formatach (e-book, audiobook, książka drukowana)
  public $alternative_format_record_references = array();

  //! Informacja o dostępności produktów w sieci dystrybucji (lista instancji ElibriSupplyDetail)
  public $supply_details = array();

  //! Dodatkowa klasyfikacja sprzedażowa używana przez wydawcę, w tej chwili wykorzystywana jedynie przez grupę Foksal
  public $additional_trade_information;

  //! Lista twórców związanych z książką - lista instancji ElibriContributor
  public $contributors = array();

  //! true, jeśli wydawca zaznaczył, że produkt nie ma twórców (element NoContributor)
  public $no_contributor = False;

  //! Lista języków, w jakich napisana jest książka, lista instancji ElibriLanguage
  public $languages = array();

  //! Lista kategorii, do których należy produkt - lista instancji  ElibriSubject
  public $subjects = array();

  //! Lista słów kluczowych (tagów)
  public $keywords = array();

  //! Lista kategorii Thema, do których należy produkt - lista instacji ElibriSubject
  public $thema_subjects = array();

  //! Wersja klasyfikacji Thema, np. '1.6'
  public $thema_version;

  //! Lista kategorii wydawcy, do których należy produkt - lista instancji ElibriSubject
  public $publisher_categories = array();

  //! Osoby i organizacje będące tematem książki - lista instancji ElibriNameAsSubject
  public $names_as_subject = array();

  //! Kolekcje (serie), do których należy produkt - lista instancji ElibriCollection, patrz też $series
  public $collections = array();

  //! Lista plików towarzyszących produktowi - patrz również $cover_cover, lista instancji  ElibriSupportingResource
  public $supporting_resources = array();

  //! Informacje o wydawnictwie - instanja ElibriPublisher, patrz też $publisher_id i $publisher_name
  public $publisher;

  //! kod ONIX-a, patrz $current_state
  public $publishing_status;

  //! Tablica identyfikatorów produktów w hurtowniach, w postaci tabeli asociacyjnej nazwa hurtowni => identyfikator.
  //! Identyfikatory produktów powiązanych są w $related_products i $alternative_format_record_references
  public $proprietary_identifiers = array();

  //! Czy produkt jest sprzedawany na  wyłączność w jeden sieci na jakiś czas? true albo false
  public $sales_restrictions;

  //! Jeśli produkt będzie sprzedawany na wyłączność, to tutaj znajdziesz szczegółowe informacje, instancja ElibriSalesRestriction
  public $sales_restrictions_info;

  //! Czy sprzedaż produktu jest ograniczona do teresu Polski? (flaga bool)
  public $sale_restricted_to_poland;

  //! Kraje, w których produkt może być sprzedawany (kody ISO), np. array('PL')
  public $territory_countries = array();

  //! Regiony, w których produkt może być sprzedawany, np. array('WORLD')
  public $territory_regions = array();

  //! Czy licencja jest nieograniczona czasowo (tylko produkty elektroniczne, bool)
  public $unlimited_licence;

  //! Data końca licencji na sprzedaż w formacie YYYYMMDD (tylko produkty elektroniczne, jeśli $unlimited_licence jest False)
  public $licence_limited_to_before_type_cast;

  //! Data końca licencji na sprzedaż jako Array(rok, miesiąc, dzień) - (tylko produkty elektroniczne, jeśli $unlimited_licence jest False)
  public $parsed_licence_limited_to;

  //! Data końca licencji na sprzedaż, jako instancja DateTime, (tylko produkty elektroniczne, jeśli $unlimited_licence jest False)
  public $licence_limited_to;

  //! Data, od której produkt można sprzedawać (początek dystrybucji), jako instancja DateTime
  public $distribution_start;

  //! Dostępne formaty elektronicznych produktów (lista z wyborem wartości: MOBI, EPUB, PDF, MP3)
  public $digital_formats;

  //! Pierwszy sposób zabezpieczenia pliku (tylko elektroniczne produktu), np. WATERMARK - patrz $technical_protections
  public $technical_protection;

  //! Wszystkie sposoby zabezpieczenia pliku, np. array('WATERMARK', 'LCP') - patrz ElibriDictEpubTechnicalProtection
  public $technical_protections = array();

  //! Licencja, na której udostępniony jest produkt (np. Creative Commons) - instancja ElibriEpubLicense albo NULL
  public $epub_license;

  //! Czy istnieje informacja o możliwości udostępnienia fragmentu książki (tylko produkty elektroniczne - flaga bool)
  public $excerpt_info;

  //! Jeśli $excerpt_info jest True, to flaga $excerpt_publishing_allowed zawiera informację, czy wydawca zgadza się na opublikowanie fragmentu e-booka
  public $excerpt_publishing_allowed;

  //! Jeśli $excerpt_publishing_allowed, to flaga $excerpt_publishing_with_limit zawiera informcję, czy wydawca nałożył limit na wielkość publikowanego materiału
  public $excerpt_publishing_with_limit;

  //! Jeśli $excerpt_publishing_with_limit jest True, to w polu $excerpt_limit_quantity jest informacja na temat limitu co do ilości publikowanego materiału
  public $excerpt_limit_quantity;

  //! Jednostka miary, w którym wyrażona jest liczba w polu $excerpt_limit_quantity (w tej chwili CHARACTERS lub PERCENTAGE)
  public $excerpt_limit_unit;

  //! Informacje o fragmentach (dotyczy produktów cyfrowych) - lista instancji ElibriExcerptInfo
  public $excerpt_infos = array();

  //! Informacje o plikach master (dotyczy produktów cyfrowych) - lista instancji ElibriFileInfo
  public $file_infos = array();

  //! Dane podmiotu odpowiedzialnego za produkt
  public $safety_contact;

  //! Produkt Ma logo ‘CE’
  public $carries_ce_logo = False;

  //! Produkt jest oznaczony symbolem ’nieprzeznaczony dla dzieci poniżej 3 roku życia’
  public $carries_unsuitable_for_children_below_3_logo = False;

  //! Produkt posiada certyfikat EN71
  public $carries_en71_logo = False;


  //! Tekstowe ostrzeżenie dotyczące wieku
  public $minimum_age_warning;

  //! Tekstowe ostrzeżenie o bezpieczeństwie produktu
  public $toy_safety_warning;

  //! Link to pliku PDF dokumentującego nadanie certyfikatu EN71
  public $declaration_of_conformity_url;

  //! Lista identyfikatorów - patrz pola $ean, $isbn, $proprietary_identifiers
  private $identifiers = array();

  //! Wymiary i waga dokładnie tak, jak w ONIX-ie (np. 90.5) - pola $height, $width, $thickness i $weight są zaokrąglone w dół
  private $exact_measurements = array();

  //! Tytuły produktu - lista instancji ElibriTitleDetail
  private $title_details = array();

  //! Dodatkowe liczby opisujące książkę - patrz page_count, duration, file_size
  private $extents = array();

  //! Wiek czytelnika - partz pola $reading_age_from i $reading_age_to
  private $audience_ranges = array();

  //! Lista wszystkich tekstów towarzyszących produktowi - patrz  $table_of_contents, $description, $short_description, $reviews, $excerpts
  private $text_contents = array();

  //! @brief kody ProductRelationCode oznaczające tę samą książkę w innym formacie
  //! Elibri wysyła '24', ONIX przewiduje dla tej relacji '06' (alternative format) - oba kody są traktowane tak samo
  private static $alternative_format_relation_codes = array("06", "24");

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->record_reference = ElibriXml::value($xml_fragment, "RecordReference");
    $this->notification_type = ElibriXml::value($xml_fragment, "NotificationType");
    $this->deletion_text = ElibriXml::value($xml_fragment, "DeletionText");

    //product identifiers - tylko identyfikatory samego produktu, bez identyfikatorów produktów powiązanych
    foreach (ElibriXml::nodes($xml_fragment, "ProductIdentifier") as $product_identifier_element) {
      $pid = new ElibriProductIdentifier($product_identifier_element);
      $this->identifiers[] = $pid;
      if ($pid->proprietary) {
        $this->proprietary_identifiers[(string) $pid->type_name] = $pid->value;
      } else if ($pid->identifier_type) {
        $field = strtolower($pid->identifier_type); //ean, isbn13, doi
        if ($this->$field === NULL) {
          $this->$field = $pid->value;
        }
      }
    }

    $this->isbn13_with_hyphens = $this->isbn13;

    //descriptive detail
    $descriptive_detail = ElibriXml::node($xml_fragment, "DescriptiveDetail");
    if ($descriptive_detail) {
      $this->parseDescriptiveDetail($descriptive_detail);
    }

    //collateral
    $collateral_detail = ElibriXml::node($xml_fragment, "CollateralDetail");
    if ($collateral_detail) {
      $this->parseCollateralDetail($collateral_detail);
    }

    //publishing detail
    $publishing_detail = ElibriXml::node($xml_fragment, "PublishingDetail");
    if ($publishing_detail) {
      $this->parsePublishingDetail($publishing_detail);
    }

    //related material products
    foreach (ElibriXml::nodes($xml_fragment, "RelatedMaterial/RelatedProduct") as $xrelated) {
      $related = new ElibriRelatedProduct($xrelated);
      $this->related_products[] = $related;
      if (in_array($related->relation_code, self::$alternative_format_relation_codes, true)) {
        foreach ($related->identifiers as $identifier) {
          if ($identifier->proprietary) {
            $this->alternative_format_record_references[] = $identifier->value;
          }
        }
      }
    }

    $this->computeState();

    //Supply detail
    foreach (ElibriXml::nodes($xml_fragment, "ProductSupply/SupplyDetail") as $xsupply) {
      $this->supply_details[] = new ElibriSupplyDetail($xsupply);
    }

    foreach ($this->supply_details as $supply) {

      foreach ($supply->prices as $price) {
        if ($price->is_consumer_price()) {

          if ($price->price_date_type == ElibriDictPriceDateRole::UNTIL_DATE) {
            $this->cover_price = $price->amount;
            $this->current_price_until = $price->price_date_value;
            $this->currrent_price_until = $price->price_date_value;
          } else if ($price->price_date_type == ElibriDictPriceDateRole::FROM_DATE) {
            $this->future_cover_price = $price->amount;
            $this->future_price_from = $price->price_date_value;
          } else {
            $this->cover_price = $price->amount;
          }

          $this->vat = $price->vat;
        }
      }

      if ($supply->supplier_own_coding !== NULL) {
        $this->additional_trade_information = $supply->supplier_own_coding;
      }
    }

    foreach (ElibriXml::nodes($xml_fragment, "ProductionDetail/ProductionManifest/BodyManifest/BodyResource") as $node) {
      $file_info = new ElibriFileInfo($node);
      $this->file_infos[] = $file_info;
    }

  }

  private function parsePublishingDetail($publishing_node) {

    $ximprint = ElibriXml::node($publishing_node, "Imprint");
    if ($ximprint) {
      $imprint = new ElibriImprint($ximprint);
      $this->imprint_name = $imprint->name;
      $this->imprint_id = $imprint->id;
    }

    $xpublisher = ElibriXml::node($publishing_node, "Publisher");
    if ($xpublisher) {
      $publisher = new ElibriPublisher($xpublisher);
      $this->publisher_id = $publisher->id;
      $this->publisher = $publisher;
      $this->publisher_name = $publisher->name;
      $this->publisher_website = $publisher->website;
    }

    $this->city_of_publication = ElibriXml::value($publishing_node, "CityOfPublication");

    $xcontact = ElibriXml::select($publishing_node, "ProductContact", "ProductContactRole", ElibriDictProductContactRole::PRODUCT_SAFETY_CONTACT);
    if ($xcontact) {
      $this->safety_contact = new ElibriSafetyContact($xcontact);
    }

    $this->publishing_status = ElibriXml::value($publishing_node, "PublishingStatus");

    //publishing dates
    $xdate = ElibriXml::select($publishing_node, "PublishingDate", "PublishingDateRole", ElibriDictPublishingDateRole::PUBLICATION_DATE);
    if ($xdate) {
      $this->publishing_date = new ElibriPublishingDate($xdate);
      $this->parsed_publishing_date = $this->publishing_date->parsed;
      if (count($this->parsed_publishing_date) == 3) {
        $this->premiere = ElibriDate::fromOnix(implode("", $this->parsed_publishing_date));
      }
    }

    $this->distribution_start = ElibriDate::fromOnix(
      ElibriXml::selectValue($publishing_node, "PublishingDate", "PublishingDateRole", ElibriDictPublishingDateRole::PREORDER_EMBARGO_DATE, "Date"));

    $licence_limited_to = ElibriXml::selectValue($publishing_node, "PublishingDate", "PublishingDateRole", ElibriDictPublishingDateRole::OUT_OF_PRINT_DATE, "Date");
    $this->licence_limited_to = ElibriDate::fromOnix($licence_limited_to);
    if ($this->licence_limited_to) {
      $this->licence_limited_to_before_type_cast = $licence_limited_to;
      $this->parsed_licence_limited_to = ElibriPublishingDate::parseDate($licence_limited_to, 'YYYYMMDD');
      $this->unlimited_licence = False;
    } else {
      $this->unlimited_licence = True;
    }

    //publishing det restrictions
    $xrestriction = ElibriXml::node($publishing_node, "SalesRights/SalesRestriction");
    if (!$xrestriction) {
      //w ONIX-ie 3.0 SalesRestriction jest bezpośrednio w PublishingDetail
      $xrestriction = ElibriXml::node($publishing_node, "SalesRestriction");
    }
    if ($xrestriction) {
      $this->sales_restrictions_info = new ElibriSalesRestriction($xrestriction);
      $this->sales_restrictions = true;
      //wyłączność bez daty końca (np. e-book dostępny tylko w jednej sieci) nie zmienia daty premiery
      if ($this->sales_restrictions_info->end_date !== NULL) {
        $this->premiere = $this->sales_restrictions_info->end_date_as_datetime;
        $this->parsed_publishing_date = $this->premiere ? ElibriPublishingDate::parseDate($this->sales_restrictions_info->end_date, 'YYYYMMDD') : array();
      }
    } else {
      $this->sales_restrictions = false;
    }

    //ograniczenia terytorialne
    foreach (ElibriXml::values($publishing_node, "SalesRights/Territory/CountriesIncluded") as $countries) {
      $this->territory_countries = array_merge($this->territory_countries, preg_split('/[ \t\r\n]+/', $countries, -1, PREG_SPLIT_NO_EMPTY));
    }
    foreach (ElibriXml::values($publishing_node, "SalesRights/Territory/RegionsIncluded") as $regions) {
      $this->territory_regions = array_merge($this->territory_regions, preg_split('/[ \t\r\n]+/', $regions, -1, PREG_SPLIT_NO_EMPTY));
    }
    $this->sale_restricted_to_poland = ($this->territory_countries === array("PL"));
  }

  private function parseCollateralDetail($collateral_node) {
     foreach (ElibriXml::nodes($collateral_node, "TextContent") as $xml_fragment) {
        $textcontent = new ElibriTextContent($xml_fragment);
        if ($textcontent->audience == ElibriDictContentAudience::UNRESTRICTED) {
          //teksty występujące pojedynczo: liczy się pierwszy tekst danego typu
          $single = array(
            ElibriDictOtherTextType::TABLE_OF_CONTENTS => "table_of_contents",
            ElibriDictOtherTextType::MAIN_DESCRIPTION => "description",
            ElibriDictOtherTextType::SHORT_DESCRIPTION => "short_description",
            ElibriDictOtherTextType::SHORT_COLLECTION_DESCRIPTION => "short_collection_description",
            ElibriDictOtherTextType::LIST_OF_CONTENTS => "list_of_contents",
            ElibriDictOtherTextType::OPEN_ACCESS_STATEMENT => "open_access_statement",
          );
          if (isset($single[$textcontent->type])) {
            $field = $single[$textcontent->type];
            if (!$this->$field) {
              $this->$field = $textcontent;
            }
          } else if ($textcontent->type == ElibriDictOtherTextType::REVIEW) {
            $this->reviews[] = $textcontent;
          } else if ($textcontent->type == ElibriDictOtherTextType::EXCERPT) {
            $this->excerpts[] = $textcontent;
          }
        }
        $this->text_contents[] = $textcontent;
      }

      //supporting resources
      foreach (ElibriXml::nodes($collateral_node, "SupportingResource") as $xml_fragment) {
        $resource = new ElibriSupportingResource($xml_fragment);
        if ($resource->content_type == ElibriDictResourceContentType::FRONT_COVER) {
          if (!$this->front_cover) {
            $this->front_cover = $resource;
          }
        } else if ($resource->content_type == ElibriDictResourceContentType::WIDGET) {
          $this->preview_exists = True;
        } else if ($this->is_digital_excerpt($resource)) {
          foreach (ElibriXml::nodes($xml_fragment, "ResourceVersion") as $node) {
            $excerpt_info = new ElibriExcerptInfo($node);
            $this->excerpt_infos[] = $excerpt_info;
          }
        }
        $this->supporting_resources[] = $resource;
      }
  }

  //! czy zasób jest fragmentem e-booka albo audiobooka, opisanym w $excerpt_infos
  private function is_digital_excerpt($resource) {
    return ($resource->content_type == ElibriDictResourceContentType::SAMPLE_CONTENT) &&
           (($this->product_form == ElibriDictProductFormCode::EBOOK) || ($this->product_form == ElibriDictProductFormCode::AUDIO_DOWNLOADABLE_FILE));
  }

  private function parseDescriptiveDetail($descriptive_detail) {
    $this->product_composition = ElibriXml::value($descriptive_detail, "ProductComposition");
    $this->onix_product_form = ElibriXml::value($descriptive_detail, "ProductForm");
    $this->product_form = $this->onix_product_form;
    foreach (ElibriXml::values($descriptive_detail, "ProductFormDetail") as $code) {
      //plik mobi: Elibri wysyła kod E127 (Mobipocket), choć ONIX przewiduje dla niego E116 (Amazon Kindle) - oba są zapisywane jako E116
      $this->product_form_details[] = ($code === ElibriDictProductFormDetail::MOBIPOCKET) ? ElibriDictProductFormDetail::AMAZON_KINDLE : $code;
    }
    if (substr((string) $this->product_form, 0, 1) == "B") {
      if (!$this->cover_type) {
        $this->cover_type = CoverType::determine($this->product_form, $this->product_form_details);
      }
      foreach ($this->product_form_details as $code) {
        $finishing = ElibriSpec::atom('Finishing', $code);
        if ($finishing) {
          $this->finishings[] = $code;
          $this->finishing_names[] = $finishing->const_name;
          $this->finishing_name_descriptions[] = $finishing->name["pl"];
        }
      }
      $this->product_form = "BA";
    }

    $this->product_packaging = ElibriXml::value($descriptive_detail, "ProductPackaging");
    $this->product_packaging_name = ElibriSpec::name('ProductPackaging', $this->product_packaging);
    $this->product_packaging_name_description = ElibriSpec::description('ProductPackaging', $this->product_packaging);
    $this->product_form_name = ElibriSpec::name('ProductFormCode', $this->product_form);

    //ProductFormFeautures - liczba graczy, czas gry itd.
    list($this->number_of_pieces) = $this->parseFeatureRange($descriptive_detail, ElibriDictProductFormFeatureType::NUMBER_OF_GAME_PIECES);
    list($this->players_number_from, $this->players_number_to) = $this->parseFeatureRange($descriptive_detail, ElibriDictProductFormFeatureType::GAME_PLAYERS);
    list($this->playing_time_from, $this->playing_time_to) = $this->parseFeatureRange($descriptive_detail, ElibriDictProductFormFeatureType::GAME_PLAY_TIME);

    //bezpieczeństwo zabawek - dla każdego rodzaju ostrzeżenia liczy się pierwszy ProductFormFeature
    $warnings_seen = array();
    foreach (ElibriXml::nodes($descriptive_detail, "ProductFormFeature") as $feature) {
      if (ElibriXml::value($feature, "ProductFormFeatureType") !== ElibriDictProductFormFeatureType::EU_TOY_SAFETY_HAZARD_WARNING) {
        continue;
      }
      $warning_type = ElibriXml::value($feature, "ProductFormFeatureValue");
      if ($warning_type === NULL || isset($warnings_seen[$warning_type])) {
        continue;
      }
      $warnings_seen[$warning_type] = True;

      if ($warning_type == ElibriDictToySafetyHazardWarningType::CARRIES_CE_LOGO) {
        $this->carries_ce_logo = True;
      } else if ($warning_type == ElibriDictToySafetyHazardWarningType::CARRIES_MINIMUM_AGE_WARNING) {
        $this->minimum_age_warning = ElibriXml::value($feature, "ProductFormFeatureDescription");
      } else if ($warning_type == ElibriDictToySafetyHazardWarningType::UNSUITABLE_FOR_CHILDREN_AGES_0_3) {
        $this->carries_unsuitable_for_children_below_3_logo = True;
      } else if ($warning_type == ElibriDictToySafetyHazardWarningType::CARRIES_EU_TOY_SAFETY_WARNING) {
        $this->toy_safety_warning = ElibriXml::value($feature, "ProductFormFeatureDescription");
      } else if ($warning_type == ElibriDictToySafetyHazardWarningType::DECLARATION_OF_CONFORMITY_AVAILABLE) {
        $this->declaration_of_conformity_url = ElibriXml::value($feature, "ProductFormFeatureDescription");
      } else if ($warning_type == ElibriDictToySafetyHazardWarningType::CARRIES_EN71_LOGO) {
        $this->carries_en71_logo = True;
      }
    }

    //wymiary produktu
    $measures = array(
      ElibriDictMeasureType::HEIGHT => "height",
      ElibriDictMeasureType::WIDTH => "width",
      ElibriDictMeasureType::THICKNESS => "thickness",
      ElibriDictMeasureType::WEIGHT => "weight",
    );
    foreach ($measures as $measure_type => $field) {
      $xmeasure = ElibriXml::select($descriptive_detail, "Measure", "MeasureType", $measure_type);
      if ($xmeasure) {
        $msr = new ElibriMeasure($xmeasure);
        $this->$field = $msr->measurement;
        $this->exact_measurements[$field] = $msr->exact_measurement;
      }
    }

    //skala mapy
    $this->map_scale = ElibriXml::number(ElibriXml::value($descriptive_detail, "MapScale"));

    //PKWiU + CN
    $this->pkwiu = ElibriXml::selectValue($descriptive_detail, "ProductClassification", "ProductClassificationType",
                                          ElibriDictProductClassificationType::PKWIU, "ProductClassificationCode");
    $this->cn_code = ElibriXml::selectValue($descriptive_detail, "ProductClassification", "ProductClassificationType",
                                            ElibriDictProductClassificationType::CN, "ProductClassificationCode");

    //country of manufacture
    $this->country_of_manufacture = ElibriXml::value($descriptive_detail, "CountryOfManufacture");

    //serie
    foreach (ElibriXml::nodes($descriptive_detail, "Collection") as $coll) {
      $collection = new ElibriCollection($coll);
      $this->collections[] = $collection;
      $element = $collection->title_detail ? $collection->title_detail->series_level() : NULL;
      $this->series[] = array($element ? $element->title : NULL, $element ? $element->part_number : NULL);
      $this->series_names[] = $element ? $element->title : NULL;
    }

    //titles
    $main_title_detail = NULL;
    foreach (ElibriXml::nodes($descriptive_detail, "TitleDetail") as $xml_fragment) { //find only immediatly children
      $title_detail = new ElibriTitleDetail($xml_fragment);
      $this->title_details[] = $title_detail;

      if ($title_detail->type == ElibriDictTitleType::DISTINCTIVE_TITLE) {
        if (!$main_title_detail) {
          //tytułem produktu jest pierwszy TitleDetail typu 01
          $main_title_detail = $title_detail;

          //w wyjątkowych sytuacjach książka może mieć tylko tytuł na poziomie kolekcji
          if ($title_detail->product_level()) {
            $this->title = $title_detail->product_level()->title;
            $this->subtitle = $title_detail->product_level()->subtitle;
          }
          if ($title_detail->collection_level()) {
            $this->collection_title = $title_detail->collection_level()->title;
            $this->collection_part = $title_detail->collection_level()->part_number;
            $this->collection_part_number = $this->collection_part;
          }

          $this->full_title = $title_detail->full_title();

        } else if ($this->title_eng === NULL && $title_detail->product_level() && $title_detail->product_level()->language === "eng") {
          //kolejny TitleDetail typu 01 zawiera tytuł w innym języku
          $this->title_eng = $title_detail->product_level()->title;
        }
      } else if ($title_detail->type == ElibriDictTitleType::ORIGINAL_TITLE) {
        if ($this->original_title === NULL) {
          $this->original_title = $title_detail->full_title_or_null();
        }
      } else if ($title_detail->type ==  ElibriDictTitleType::DISTRIBUTORS_TITLE) {
        if ($this->trade_title === NULL) {
          $this->trade_title = $title_detail->full_title_or_null();
        }
      }
    }

    if ($main_title_detail) {
      $this->assignVolumeNumber($main_title_detail);
    }

    //descriptive detail - contributor
    foreach (ElibriXml::nodes($descriptive_detail, "Contributor") as $xml_fragment) {
      $this->contributors[] = new ElibriContributor($xml_fragment);
    }
    $this->no_contributor = (ElibriXml::node($descriptive_detail, "NoContributor") !== NULL);

    //descriptive detail - edition statement
    $this->edition_statement = ElibriXml::value($descriptive_detail, "EditionStatement");

    foreach (ElibriXml::values($descriptive_detail, "EditionType") as $code) {
      $this->edition_types[] = $code;
      $edition_type = ElibriSpec::atom('EditionType', $code);
      if ($edition_type) {
        $this->edition_type_names[] = $edition_type->const_name;
        $this->edition_type_descriptions[] = $edition_type->name["pl"];
      }
    }
    if (count($this->edition_types) > 0) {
      $this->edition_type = $this->edition_types[0];
      $this->edition_type_name = ElibriSpec::name('EditionType', $this->edition_type);
      $this->edition_type_description = ElibriSpec::description('EditionType', $this->edition_type);
    }

    //descriptive details - langage
    foreach (ElibriXml::nodes($descriptive_detail, "Language") as $xml_fragment) {
      $this->languages[] = new ElibriLanguage($xml_fragment);
    }

    //descriptive detail - extent
    foreach (ElibriXml::nodes($descriptive_detail, "Extent") as $xml_fragment) {
      $this->extents[] = new ElibriExtent($xml_fragment);
    }
    $this->number_of_pages = ElibriXml::selectValue($descriptive_detail, "Extent", "ExtentType", ElibriDictExtentType::PAGE_COUNT, "ExtentValue");
    $this->file_size = ElibriXml::selectValue($descriptive_detail, "Extent", "ExtentType", ElibriDictExtentType::FILE_SIZE, "ExtentValue");
    $this->duration = ElibriXml::selectValue($descriptive_detail, "Extent", "ExtentType", ElibriDictExtentType::DURATION, "ExtentValue");
    $this->number_of_characters = ElibriXml::number(
      ElibriXml::selectValue($descriptive_detail, "Extent", "ExtentType", ElibriDictExtentType::TEXT_LENGTH, "ExtentValue"));

    //descriptive detail - number of illustrations
    $this->number_of_illustrations = ElibriXml::value($descriptive_detail, "NumberOfIllustrations");

    //descriptive detail - subject
    foreach (ElibriXml::nodes($descriptive_detail, "Subject") as $xml_fragment) {
      $subject = new ElibriSubject($xml_fragment);
      $this->subjects[] = $subject;
      if ($subject->is_thema) {
        if (count($this->thema_subjects) == 0) {
          $this->thema_version = $subject->scheme_version;
        }
        $this->thema_subjects[] = $subject;
      } else if ($subject->is_keyword) {
        //słowa kluczowe we wszystkich językach, rozdzielone średnikami
        foreach ($subject->heading_texts as $heading_text) {
          foreach (explode(";", $heading_text) as $keyword) {
            $keyword = trim($keyword, ElibriXml::WHITESPACE);
            if ($keyword !== "") {
              $this->keywords[] = $keyword;
            }
          }
        }
      } else if ($subject->scheme_identifier === ElibriDictSubjectSchemeIdentifier::PROPRIETARY) {
        $this->publisher_categories[] = $subject;
      }
    }

    //descriptive detail - osoby i organizacje będące tematem książki
    foreach (ElibriXml::nodes($descriptive_detail, "NameAsSubject") as $xml_fragment) {
      $this->names_as_subject[] = new ElibriNameAsSubject($xml_fragment);
    }

    //descriptive detail - audience range
    foreach (ElibriXml::nodes($descriptive_detail, "AudienceRange") as $xml_fragment) {
       $audience = new ElibriAudienceRange($xml_fragment);

       if (!isset($this->audience_ranges[(string) $audience->precision_name])) {
         $this->audience_ranges[(string) $audience->precision_name] = $audience;
       }

       if ($audience->precision == ElibriDictAudienceRangePrecision::FROM) {
         if ($this->reading_age_from === NULL) $this->reading_age_from = $audience->value;
       } else if ($audience->precision == ElibriDictAudienceRangePrecision::TO) {
         if ($this->reading_age_to === NULL) $this->reading_age_to = $audience->value;
       }
    }

    //formaty plików
    if ($this->product_form == "EA") {
      $this->digital_formats = array();
      foreach ($this->product_form_details as $code) {
         $format = self::digitalFormatName($code);
         if ($format !== NULL) {
           $this->digital_formats[] = $format;
         }
      }
    }
    //zabezpiecznie
    foreach (ElibriXml::values($descriptive_detail, "EpubTechnicalProtection") as $protection) {
      $this->technical_protections[] = ElibriSpec::name('EpubTechnicalProtection', $protection);
    }
    if (count($this->technical_protections) > 0) {
      $this->technical_protection = $this->technical_protections[0];
    }

    //licencja, na której udostępniony jest produkt
    $xlicense = ElibriXml::node($descriptive_detail, "EpubLicense");
    if ($xlicense) {
      $this->epub_license = new ElibriEpubLicense($xlicense);
    }

    //informacje o fragmencie
    if ($descriptive_detail->getElementsByTagName("EpubUsageConstraint")->length > 0) {
      $this->excerpt_info = True;
      $status = FirstNodeValue::get($descriptive_detail, "EpubUsageStatus");
      if ($status == ElibriDictEpubUsageStatus::PROHIBITED) {
        $this->excerpt_publishing_allowed = False;
      } else {
        $this->excerpt_publishing_allowed = True;
        if ($status == ElibriDictEpubUsageStatus::LIMITED) {
          $this->excerpt_publishing_with_limit = True;
          $excerpt_limitation_dom = $descriptive_detail->getElementsByTagName("EpubUsageLimit")->item(0);
          if ($excerpt_limitation_dom) {
            $this->excerpt_limit_quantity = FirstNodeValue::get($excerpt_limitation_dom, "Quantity");
            $this->excerpt_limit_unit = ElibriSpec::name('EpubUsageUnit', FirstNodeValue::get($excerpt_limitation_dom, "EpubUsageUnit"));
          }
        } else {
          $this->excerpt_publishing_with_limit = False;
        }
      }
    } else {
      $this->excerpt_info = False;
    }

    //issn - z pierwszej serii, która go ma
    foreach ($this->collections as $collection) {
      if ($collection->issn !== NULL) {
        $this->issn_with_hyphens = $collection->issn;
        $this->issn = preg_replace('/[^0-9X]/', '', $collection->issn);
        break;
      }
    }

  }

  //! nazwa formatu pliku dla kodu ProductFormDetail, np. 'EPUB'; plik mobi (E116) to 'MOBI'
  private static function digitalFormatName($code) {
    $name = ElibriSpec::name('ProductFormDetail', $code);
    return in_array($name, array("AMAZON_KINDLE", "MOBIPOCKET"), true) ? "MOBI" : $name;
  }

  //! @brief liczba elementów, graczy albo minut gry: array(od, do) odczytane z ProductFormFeature danego typu
  //! Wartość jest w ProductFormFeatureValue albo, gdy go nie ma, w ProductFormFeatureDescription, np. "2-5 graczy"
  private function parseFeatureRange($descriptive_detail, $feature_type) {
    $feature = ElibriXml::select($descriptive_detail, "ProductFormFeature", "ProductFormFeatureType", $feature_type);
    $text = ElibriXml::value($feature, "ProductFormFeatureValue");
    if ($text === NULL) {
      $text = ElibriXml::value($feature, "ProductFormFeatureDescription");
    }
    if ($text === NULL) {
      return array(NULL, NULL);
    }
    $parts = explode("-", $text, 2);
    $from = trim($parts[0], ElibriXml::WHITESPACE);
    $to = NULL;
    if (count($parts) == 2) {
      $words = preg_split('/[ \t\r\n]+/', $parts[1], -1, PREG_SPLIT_NO_EMPTY);
      if (count($words) > 0) {
        $to = $words[0];
      }
    }
    return array($from, $to);
  }

  //! @brief numer tomu zapisany przy tytule produktu trafia tam, gdzie numeru brakuje
  //! Elibri zapisuje numer tomu przy nazwie cyklu albo serii, ale ONIX zaleca zapisywanie go przy tytule produktu
  //! (TitleElement poziomu 01). Taki numer jest numerem w cyklu (to ustala już ElibriTitleDetail), a także numerem w serii,
  //! gdy seria jest jedynym miejscem, w którym brakuje numeru, albo gdy nazywa się tak samo, jak cykl.
  private function assignVolumeNumber($main_title_detail) {
    $volume_number = $main_title_detail->volume_number;
    if ($volume_number === NULL) {
      return;
    }

    $series_without_number = array();
    foreach ($this->series as $index => $series) {
      if ($series[1] === NULL) $series_without_number[] = $index;
    }

    $cycle = $main_title_detail->collection_level();
    $candidates = count($series_without_number) + ($main_title_detail->volume_number_moved_to_collection ? 1 : 0);

    if ($candidates == 1 && count($series_without_number) == 1) {
      $this->series[$series_without_number[0]][1] = $volume_number;
    } else if ($candidates > 1 && $cycle) {
      foreach ($series_without_number as $index) {
        if ($this->series[$index][0] === $cycle->title) {
          $this->series[$index][1] = $volume_number;
          break;
        }
      }
    }
  }

  private function exact_measurement($field) {
    return isset($this->exact_measurements[$field]) ? $this->exact_measurements[$field] : NULL;
  }

  //! @brief Produkt w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  //! @return Array - wszystkie pola specyfikacji są zawsze obecne; proprietary_identifiers jest obiektem, żeby w JSON-ie zawsze było {}
  function to_spec_array() {
    $ebook = ($this->product_form == ElibriDictProductFormCode::EBOOK);

    $series = array();
    foreach ($this->series as $s) {
      $series[] = array("name" => $s[0], "number_within_series" => $s[1]);
    }

    $thema_subjects = array();
    foreach ($this->thema_subjects as $subject) {
      $thema_subjects[] = array("code" => $subject->code, "heading_texts" => $subject->heading_texts);
    }

    $publisher_categories = array();
    foreach ($this->publisher_categories as $subject) {
      $publisher_categories[] = array("code" => $subject->code, "name" => $subject->heading_text);
    }

    //okładka jest w front_cover, a fragmenty e-booków i audiobooków w excerpt_infos
    $supporting_resources = array();
    foreach ($this->supporting_resources as $resource) {
      if ($resource->content_type == ElibriDictResourceContentType::FRONT_COVER || $this->is_digital_excerpt($resource)) {
        continue;
      }
      $supporting_resources[] = $resource->to_spec_array();
    }

    $edition_type_names = array();
    $edition_type_descriptions = array();
    foreach ($this->edition_types as $code) {
      $edition_type_names[] = ElibriSpec::name('EditionType', $code);
      $edition_type_descriptions[] = ElibriSpec::description('EditionType', $code);
    }

    return array(
      "record_reference" => $this->record_reference,
      "notification_type" => $this->notification_type,
      "deletion_text" => $this->deletion_text,
      "isbn13" => $this->isbn13,
      "ean" => $this->ean,
      "doi" => $this->doi,
      "proprietary_identifiers" => (object) $this->proprietary_identifiers,
      "product_composition" => $this->product_composition,
      "onix_product_form" => $this->onix_product_form,
      "product_form" => $this->product_form,
      "product_form_name" => $this->product_form_name,
      "product_form_details" => $this->product_form_details,
      "cover_type" => $this->cover_type,
      "finishings" => $this->finishings,
      "finishing_names" => $this->finishing_names,
      "finishing_name_descriptions" => $this->finishing_name_descriptions,
      "product_packaging" => $this->product_packaging,
      "product_packaging_name" => $this->product_packaging_name,
      "product_packaging_name_description" => $this->product_packaging_name_description,
      "digital_formats" => $ebook ? array_map(array('ElibriProduct', 'digitalFormatName'), $this->product_form_details) : array(),
      "technical_protections" => $this->technical_protections,
      "epub_license" => ElibriSpec::optional($this->epub_license),
      "number_of_pieces" => ElibriXml::number($this->number_of_pieces),
      "players_number_from" => ElibriXml::number($this->players_number_from),
      "players_number_to" => ElibriXml::number($this->players_number_to),
      "playing_time_from" => ElibriXml::number($this->playing_time_from),
      "playing_time_to" => ElibriXml::number($this->playing_time_to),
      "carries_ce_logo" => (bool) $this->carries_ce_logo,
      "carries_unsuitable_for_children_below_3_logo" => (bool) $this->carries_unsuitable_for_children_below_3_logo,
      "carries_en71_logo" => (bool) $this->carries_en71_logo,
      "minimum_age_warning" => $this->minimum_age_warning,
      "toy_safety_warning" => $this->toy_safety_warning,
      "declaration_of_conformity_url" => $this->declaration_of_conformity_url,
      "height" => $this->exact_measurement("height"),
      "width" => $this->exact_measurement("width"),
      "thickness" => $this->exact_measurement("thickness"),
      "weight" => $this->exact_measurement("weight"),
      "map_scale" => $this->map_scale,
      "country_of_manufacture" => $this->country_of_manufacture,
      "cn_code" => $this->cn_code,
      "series" => $series,
      "issn" => $this->issn,
      "issn_with_hyphens" => $this->issn_with_hyphens,
      "title" => $this->title,
      "subtitle" => $this->subtitle,
      "collection_title" => $this->collection_title,
      "collection_part_number" => $this->collection_part_number,
      "title_eng" => $this->title_eng,
      "original_title" => $this->original_title,
      "contributors" => ElibriSpec::all($this->contributors),
      "no_contributor" => (bool) $this->no_contributor,
      "edition_statement" => $this->edition_statement,
      "edition_types" => $this->edition_types,
      "edition_type_names" => $edition_type_names,
      "edition_type_descriptions" => $edition_type_descriptions,
      "languages" => ElibriSpec::all($this->languages),
      "number_of_pages" => ElibriXml::number($this->number_of_pages),
      "duration" => ElibriXml::number($this->duration),
      "number_of_characters" => $this->number_of_characters,
      "number_of_illustrations" => ElibriXml::number($this->number_of_illustrations),
      "thema_subjects" => $thema_subjects,
      "thema_version" => $this->thema_version,
      "publisher_categories" => $publisher_categories,
      "keywords" => $this->keywords,
      "names_as_subject" => ElibriSpec::all($this->names_as_subject),
      "reading_age_from" => ElibriXml::number($this->reading_age_from),
      "reading_age_to" => ElibriXml::number($this->reading_age_to),
      "table_of_contents" => ElibriSpec::optional($this->table_of_contents),
      "description" => ElibriSpec::optional($this->description),
      "short_description" => ElibriSpec::optional($this->short_description),
      "short_collection_description" => ElibriSpec::optional($this->short_collection_description),
      "list_of_contents" => ElibriSpec::optional($this->list_of_contents),
      "open_access_statement" => ElibriSpec::optional($this->open_access_statement),
      "excerpts" => ElibriSpec::all($this->excerpts),
      "supporting_resources" => $supporting_resources,
      "front_cover" => $this->front_cover ? $this->front_cover->to_front_cover_spec_array() : NULL,
      "preview_exists" => (bool) $this->preview_exists,
      "excerpt_infos" => ElibriSpec::all($this->excerpt_infos),
      "imprint_name" => $this->imprint_name,
      "imprint_id" => $this->imprint_id,
      "publisher_name" => $this->publisher_name,
      "publisher_id" => ElibriXml::number($this->publisher_id),
      "publisher_website" => $this->publisher_website,
      "city_of_publication" => $this->city_of_publication,
      "safety_contact" => ElibriSpec::optional($this->safety_contact),
      "publishing_status" => $this->publishing_status,
      "current_state" => $this->current_state,
      "publishing_date" => ElibriSpec::optional($this->publishing_date),
      "premiere" => ElibriSpec::date($this->premiere),
      "distribution_start" => ElibriSpec::date($this->distribution_start),
      "licence_limited_to" => ElibriSpec::date($this->licence_limited_to),
      "unlimited_licence" => ($this->licence_limited_to === NULL),
      "sales_restrictions" => (bool) $this->sales_restrictions,
      "sales_restrictions_info" => ElibriSpec::optional($this->sales_restrictions_info),
      "territory_countries" => $this->territory_countries,
      "territory_regions" => $this->territory_regions,
      "sale_restricted_to_poland" => (bool) $this->sale_restricted_to_poland,
      "alternative_format_record_references" => $this->alternative_format_record_references,
      "file_infos" => ElibriSpec::all($this->file_infos),
      "supply_details" => ElibriSpec::all($this->supply_details),
      "cover_price" => $this->cover_price,
      "current_price_until" => ElibriSpec::date($this->current_price_until),
      "future_cover_price" => $this->future_cover_price,
      "future_price_from" => ElibriSpec::date($this->future_price_from),
      "vat" => $this->vat,
      "additional_trade_information" => $this->additional_trade_information,
    );
  }

  private function computeState() {
    if ($this->notification_type == "01") {
      $this->current_state = 'announced';
    } else if ($this->notification_type == "02") {
      if ($this->publishing_status == "02") {
        $this->current_state = 'preorder';
      } else if ($this->publishing_status == "03") {
        $this->current_state = 'indefinitely_postponed';
      } else if ($this->publishing_status == "01") {
        $this->current_state = 'cancelled';
      }
    } else if ($this->notification_type == "05") {
      $this->current_state = 'deleted';
    } else {
      if ($this->publishing_status == "04") {
        $this->current_state = 'published';
      } else if ($this->publishing_status == "07") {
        $this->current_state = 'out_of_print';
      }
    }
  }

  //! Jeśli produkt nie ma żadnego autora, to ta metoda zwróci true, inaczej false
  function no_contributors() {
   return  (count($this->contributors) == 0);
  }


  //! Jeśli autorzy nie są wymienieni z nazwiska, to zwróć true (praca zbiorowa)
  //! Autor AI albo syntezowany głos lektora nie oznacza pracy zbiorowej - patrz ElibriContributor::$ai
  function unnamed_persons() {
    foreach ($this->contributors as $c) {
      if ($c->role == ElibriDictContributorRole::AUTHOR && $c->various_persons) return true;
    }
    return false;
  }

  function translators() {

    $res = array();
    foreach ($this->contributors as $c) {
      if ($c->role == ElibriDictContributorRole::TRANSLATOR) $res[] = $c->person_name;
    }

    return $res;
  }


  //! Lista autorów: imiona i nazwiska, "AI" dla autora AI, albo array("praca zbiorowa")
  function authors() {

    $res = array();
    if ($this->unnamed_persons()) $res[] = "praca zbiorowa";
    else {
      foreach ($this->contributors as $c)
        if ($c->role == ElibriDictContributorRole::AUTHOR) $res[] = $c->ai ? "AI" : $c->person_name;
    }

    return $res;
  }
}


//! Identyfikator produktu (ISBN, EAN, numer produktu w hurtowniach)
class ElibriProductIdentifier {

  //! rodzaj identyfikatora (kod ONIX) - patrz ElibriDictProductIDType
  public $type;

  //! Jeśli typ indenfikatora jest PROPRIETARY, to wartość ta określa nazwę właściciela numeru produktu
  public $type_name;

  //! wartość
  public $value;

  //! rodzaj identyfikatora jako String - np 'PROPRIETARY', 'EAN', 'ISBN13'
  public $identifier_type;

  //! Flaga bool, czy jest to identyfikator hurtowni
  public $proprietary;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "ProductIDType");
    $this->value = ElibriXml::value($xml_fragment, "IDValue");
    $this->proprietary = ($this->type === ElibriDictProductIDType::PROPRIETARY);
    $this->type_name = ElibriXml::value($xml_fragment, "IDTypeName");
    $this->identifier_type = ElibriSpec::name('ProductIDType', $this->type);
  }

}
//! @brief Klasa reprezentująca wymiary produktu
//! @ingroup private
class ElibriMeasure {

  //! kategoria wymiaru (kod ONIX) - patrz ElibriDictMeasureType
  public $type;

  //! wartość liczbowa, zaokrąglona w dół do liczby całkowitej
  public $measurement;

  //! wartość liczbowa dokładnie tak, jak w ONIX-ie (np. 90.5), NULL jeśli nie jest liczbą
  public $exact_measurement;

  //! jednostka (używane są mm i gr)
  public $unit;

  //! kategoria wymiaru jako string ('WIDTH', 'HEIGHT', 'DEPTH', 'WEIGHT')
  public $type_name;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "MeasureType");
    $this->exact_measurement = ElibriXml::number(ElibriXml::value($xml_fragment, "Measurement"));
    $this->measurement = intval($this->exact_measurement);
    $this->unit = ElibriXml::value($xml_fragment, "MeasureUnitCode");
    $this->type_name = ElibriSpec::name('MeasureType', $this->type);
  }
}

//! Klasa reprezentująca jeden poziom tytułu lub serii
class ElibriTitleElement {

  //! poziom tytułu  (kod ONIX) - patrz ElibriDictTitleElementLevel
  public $level;

  //! część
  public $part_number;

  //! tytuł
  public $title;

  //! podtytuł
  public $subtitle;

  //! język tytułu (atrybut language elementu TitleText), np. 'pol' albo 'eng'; NULL, jeśli nie został podany
  public $language;


  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->level = ElibriXml::value($xml_fragment, "TitleElementLevel");
    $this->title = ElibriXml::value($xml_fragment, "TitleText");
    $this->part_number = ElibriXml::value($xml_fragment, "PartNumber");
    $this->subtitle = ElibriXml::value($xml_fragment, "Subtitle");
    $this->language = ElibriXml::attribute(ElibriXml::node($xml_fragment, "TitleText"), "language");
  }

  //! Pełna treść tytułu
  function full_title() {
    $res = (string) $this->title;

    if (isset($this->subtitle) && $this->subtitle !== "") {
      if (substr($res,strlen($res)-1, 1) != ".") {
        $res .= ".";
      }
      $res .= " " . $this->subtitle;
    }

    if (isset($this->part_number) && $this->part_number !== "") {
      if (is_numeric($this->part_number)) {
        $pn = "#".$this->part_number;
      } else {
        $pn = $this->part_number;
      }
      $res .= " (".$pn.")";
     }
    return $res;

  }
}

//! klasa abstrahująca tytuł jeden z tytułów książki (tytuł właściwy, oryginalny, handlowy)
class ElibriTitleDetail {

  //! typ tytułu (kod ONIX) - patrz ElibriDictTitleType
  public $type;

  //! składowe tytułu - lista instancji ElibriTitleElement
  public $elements = array();

  //! typ tytułu jako String - 'DISTINCTIVE_TITLE', 'ORIGINAL_TITLE', 'DISTRIBUTORS_TITLE'
  public $type_name;

  //! numer tomu zapisany w ONIX-ie przy tytule produktu (PartNumber w elemencie poziomu 01), NULL jeśli go tam nie było
  public $volume_number;

  //! true, jeśli numer tomu zapisany przy tytule produktu został przypisany do poziomu kolekcji - patrz opis konstruktora
  public $volume_number_moved_to_collection = False;

  //! @brief Konstruuj obiekt na bazie fragmentu xml-a
  //! Numer tomu stoi w ONIX-ie albo przy nazwie cyklu lub serii (poziom kolekcji, tak zapisuje go Elibri), albo przy tytule
  //! produktu (poziom produktu, tak zaleca ONIX). W obu przypadkach wynik jest ten sam: jeśli numer jest zapisany na poziomie
  //! produktu, a poziom kolekcji istnieje i nie ma własnego numeru, to numer należy do poziomu kolekcji.
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "TitleType");
    $this->type_name = ElibriSpec::name('TitleType', $this->type);

    foreach (ElibriXml::nodes($xml_fragment, "TitleElement") as $title_element) {
      $this->elements[] = new ElibriTitleElement($title_element);
    }

    $product = $this->product_level();
    $collection = $this->collection_level();
    if ($product) {
      $this->volume_number = $product->part_number;
      if ($collection && $product->part_number !== NULL && $collection->part_number === NULL) {
        $collection->part_number = $product->part_number;
        $product->part_number = NULL;
        $this->volume_number_moved_to_collection = True;
      }
    }
  }


  //! @brief pełen tytuł
  //! @return String - pełne brzmienie tytułu
  function full_title() {
    return (string) $this->full_title_or_null();
  }

  //! @brief pełen tytuł
  //! @return String - pełne brzmienie tytułu, albo NULL, jeśli nie ma tytułu ani na poziomie kolekcji, ani produktu
  function full_title_or_null() {
    $clt = $this->collection_level_title();
    $plt = $this->product_level_title();

    if (isset($clt) && isset($plt)) {
      if (substr($clt,strlen($clt)-1, 1) != ".") {
        $clt .= ".";
      }
      return $clt . " " . $plt;
    }
    return isset($clt) ? $clt : $plt;
  }

  //! @brief instancja tytułu - na poziomie produktu
  //! @return instancja ElibriTitleElement albo NULL
  function product_level() {
    foreach ($this->elements as $el) {
      if ($el->level == ElibriDictTitleElementLevel::PRODUCT) return $el;
    }
    return NULL;
  }

  //! @brief pełen tytuł z poziomu produktu
  //! @return String albo NULL, jeśli brakuje danych
  function product_level_title() {
    $cl = $this->product_level();
    if (isset($cl) && isset($cl->title)) return $cl->full_title(); else return NULL;
  }

  //! @brief instancja tytułu - poziom kolekcji
  //! @return instancja ElibriTitleElement albo NULL
  function collection_level() {
    foreach ($this->elements as $el) {
      if ($el->level == ElibriDictTitleElementLevel::COLLECTION) return $el;
    }
    return NULL;
  }

  //! @brief pełen tytuł z poziomu kolekcji
  //! @return String albo NULL, jeśli brakuje tytułu na poziomie kolekcji
  function collection_level_title() {
    $cl = $this->collection_level();
    if (isset($cl) && isset($cl->title)) return $cl->full_title(); else return NULL;
  }

  //! @brief element z nazwą serii i numerem w serii - dla tytułu elementu Collection
  //! @return instancja ElibriTitleElement z poziomu kolekcji, a gdy takiego nie ma - pierwszy element; NULL, jeśli tytuł nie ma elementów
  function series_level() {
    $cl = $this->collection_level();
    if (isset($cl)) return $cl;
    return count($this->elements) > 0 ? $this->elements[0] : NULL;
  }
}

//! Informacja o serii, czyli kolekcji wydawniczej (element Collection), np. lektury szkolne
class ElibriCollection {

  //! zawsze '10' - patrz ElibriDictCollectionType
  public $type;

  //! instance ElibriTitleDetail
  public $title_detail;

  //! zawsze 'PUBLISHER_COLLECTION'
  public $type_name;

  //! ISSN kolekcji (np. czasopisma), jeśli jest znany
  public $issn;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "CollectionType");
    $this->issn = ElibriXml::selectValue($xml_fragment, "CollectionIdentifier", "CollectionIDType", "02", "IDValue");
    $xtitle_detail = ElibriXml::node($xml_fragment, "TitleDetail");
    if ($xtitle_detail) {
      $this->title_detail = new ElibriTitleDetail($xtitle_detail);
    }
    $this->type_name = ElibriSpec::name('CollectionType', $this->type);
  }


  //! Pełen tytuł kolekcji
  function full_title() {
    if (isset($this->title_detail)) {
      return $this->title_detail->full_title();
    }
  }
}

//! Klasa reprezentująca osoby tworzące książkę (autor, rysownik itd)
class ElibriContributor extends ElibriAnnotatedObject {

  //! numer kolejny
  public $number;

  //! rola (kod ONIX) - patrz ElibriDictContributorRole
  public $role;

  //! pełne imię i nazwisko osoby - pole to zawsze jest obecne
  public $person_name;

  //! z jakiego języka nastąpiło tłumaczenie - najczęściej u tłumacza, ale odczytywane dla każdej roli
  public $from_language;

  //! tytuł naukowy
  public $titles_before_names;

  //! imię
  public $names_before_key;

  //! prefix nazwiska (von, van)
  public $prefix_to_key;

  //! nazwisko
  public $key_names;

  //! postfix nazwiska (najczęściej określenie zakonu, np. OP)
  public $names_after_key;

  //! biogram osoby
  public $biographical_note;

  //! kod UnnamedPersons, gdy twórca nie jest wymieniony z nazwiska (patrz ElibriDictUnnamedPersons), inaczej null:
  //! 04 - praca zbiorowa, 05-08 - głos syntetyzowany, 09 - AI (np. autor, tłumacz, projektant okładki)
  public $unnamed_persons;

  //! true, jeśli twórcami są różne osoby (praca zbiorowa, UnnamedPersons 04)
  public $various_persons = false;

  //! true, jeśli twórcą jest AI - syntezowany głos lektora (wtedy również ElibriContributor::$ai_generated_voice)
  //! albo AI w dowolnej roli, np. autor, tłumacz, projektant okładki (UnnamedPersons 09)
  public $ai = false;

  //! rola w postaci Stringa - np. 'AUTHOR'
  public $role_name;

  //! czy jest to głos wygenerowany przez AI?
  public $ai_generated_voice;

  //! rodzaj głosu wygenerowanego przez AI opisowo, np. 'Głos syntetyzowany - męski'; NULL, jeśli to nie jest głos AI
  public $ai_voice_description;

  //! nazwa głosu, jeśli zostało użyte AI
  public $voice_name;

  //! identyfikatory osoby (ISNI, VIAF) - lista instancji ElibriNameIdentifier
  public $name_identifiers = array();

  //! numer ISNI osoby, jeśli jest znany
  public $isni;

  //! numer VIAF osoby, jeśli jest znany
  public $viaf;

  //! inne znane zapisy imienia i nazwiska osoby, np. array('William Szekspir')
  public $alternative_names = array();

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {

    parent::__construct($xml_fragment);

    $this->number = ElibriXml::value($xml_fragment, "SequenceNumber");
    $this->role = ElibriXml::value($xml_fragment, "ContributorRole");
    $this->role_name = ElibriSpec::name('ContributorRole', $this->role);
    $this->from_language = ElibriXml::value($xml_fragment, "FromLanguage");
    $this->person_name = ElibriXml::value($xml_fragment, "PersonName");
    $this->titles_before_names = ElibriXml::value($xml_fragment, "TitlesBeforeNames");
    $this->names_before_key = ElibriXml::value($xml_fragment, "NamesBeforeKey");
    $this->prefix_to_key = ElibriXml::value($xml_fragment, "PrefixToKey");
    $this->key_names = ElibriXml::value($xml_fragment, "KeyNames");
    $this->names_after_key = ElibriXml::value($xml_fragment, "NamesAfterKey");
    $this->biographical_note = ElibriXml::value($xml_fragment, "BiographicalNote");
    $this->unnamed_persons = ElibriXml::value($xml_fragment, "UnnamedPersons");
    $this->ai_generated_voice = in_array($this->unnamed_persons, array(
      ElibriDictUnnamedPersons::SYNTHESISED_VOICE_MALE,
      ElibriDictUnnamedPersons::SYNTHESISED_VOICE_FEMALE,
      ElibriDictUnnamedPersons::SYNTHESISED_VOICE_UNSPECIFIED,
      ElibriDictUnnamedPersons::SYNTHESISED_VOICE_BASED_ON_REAL_VOICE,
    ), true);
    if ($this->ai_generated_voice) {
      $this->ai_voice_description = ElibriSpec::description('UnnamedPersons', $this->unnamed_persons);
    }
    $this->ai = $this->ai_generated_voice || $this->unnamed_persons === ElibriDictUnnamedPersons::AI;
    $this->various_persons = $this->unnamed_persons === ElibriDictUnnamedPersons::VARIOUS_AUTHORS;

    foreach (ElibriXml::nodes($xml_fragment, "NameIdentifier") as $identifier_fragment) {
      $identifier = new ElibriNameIdentifier($identifier_fragment);
      $this->name_identifiers[] = $identifier;
      if ($identifier->type === ElibriDictNameIdentifierType::ISNI && $this->isni === NULL) $this->isni = $identifier->value;
      if ($identifier->type === ElibriDictNameIdentifierType::VIAF && $this->viaf === NULL) $this->viaf = $identifier->value;
    }

    $this->alternative_names = ElibriAlternativeNames::get($xml_fragment);
    $this->voice_name = ElibriAlternativeNames::voiceName($xml_fragment);


  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return ElibriSpec::annotation($this) + array(
      "number" => ElibriXml::number($this->number),
      "role" => $this->role,
      "role_name" => $this->role_name,
      "from_language" => $this->from_language,
      "person_name" => $this->person_name,
      "titles_before_names" => $this->titles_before_names,
      "names_before_key" => $this->names_before_key,
      "prefix_to_key" => $this->prefix_to_key,
      "key_names" => $this->key_names,
      "names_after_key" => $this->names_after_key,
      "biographical_note" => $this->biographical_note,
      "unnamed_persons" => $this->unnamed_persons,
      "various_persons" => $this->various_persons,
      "ai" => $this->ai,
      "ai_generated_voice" => $this->ai_generated_voice,
      "ai_voice_description" => $this->ai_voice_description,
      "voice_name" => $this->voice_name,
      "isni" => $this->isni,
      "viaf" => $this->viaf,
      "alternative_names" => $this->alternative_names,
    );
  }
}

//! Pomocnicza klasa odczytująca inne zapisy imienia i nazwiska (AlternativeName)
//! @ingroup private
class ElibriAlternativeNames {

  //! NameType 00 - nieokreślony rodzaj nazwy, czyli inny zapis imienia i nazwiska
  const UNSPECIFIED = '00';

  //! @brief inne zapisy nazwy - AlternativeName z NameType 00
  //! @param $with_corporate_names czy odczytać także inne zapisy nazwy organizacji (CorporateName)
  public static function get($xml_fragment, $with_corporate_names = false) {
    $names = array();
    foreach (ElibriXml::nodes($xml_fragment, "AlternativeName") as $alternative_name) {
      if (ElibriXml::value($alternative_name, "NameType") === self::UNSPECIFIED) {
        $name = ElibriXml::value($alternative_name, "PersonName");
        if ($name === NULL && $with_corporate_names) {
          $name = ElibriXml::value($alternative_name, "CorporateName");
        }
        $names[] = $name;
      }
    }
    return $names;
  }

  //! nazwa głosu AI - AlternativeName z NameType 07 (postać fikcyjna) albo 04 (prawdziwe nazwisko aktora)
  public static function voiceName($xml_fragment) {
    foreach (ElibriXml::nodes($xml_fragment, "AlternativeName") as $alternative_name) {
      if (ElibriXml::value($alternative_name, "NameType") !== self::UNSPECIFIED) {
        return ElibriXml::value($alternative_name, "PersonName");
      }
    }
  }
}

//! Identyfikator osoby, np. ISNI albo VIAF
class ElibriNameIdentifier {

  //! rodzaj identyfikatora (kod ONIX) - patrz ElibriDictNameIdentifierType
  public $type;

  //! rodzaj identyfikatora jako string, np. 'ISNI'
  public $type_name;

  //! wartość identyfikatora
  public $value;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "NameIDType");
    $this->type_name = ElibriSpec::name('NameIdentifierType', $this->type);
    $this->value = ElibriXml::value($xml_fragment, "IDValue");
  }
}

//! Osoba albo organizacja będąca tematem książki
class ElibriNameAsSubject {

  //! imię i nazwisko osoby, NULL dla organizacji
  public $person_name;

  //! nazwa organizacji, NULL dla osoby
  public $corporate_name;

  //! inne znane zapisy imienia i nazwiska albo nazwy organizacji, np. array('Marie Curie')
  public $alternative_names = array();

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->person_name = ElibriXml::value($xml_fragment, "PersonName");
    $this->corporate_name = ElibriXml::value($xml_fragment, "CorporateName");
    $this->alternative_names = ElibriAlternativeNames::get($xml_fragment, true);
  }

  //! czy tematem jest osoba (a nie organizacja)?
  function is_person() {
    return isset($this->person_name);
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array("person_name" => $this->person_name, "corporate_name" => $this->corporate_name, "alternative_names" => $this->alternative_names);
  }
}

//! Język, w jakim jest napisana książka
class ElibriLanguage {

  //! kontekst, w jakim występuje informacja o języku (kod ONIX) - patrz  ElibriDictLanguageRole
  public $role;

  //! kod języka
  public $code;

  //! kontekst w postaci Stringa - np. 'LANGUAGE_OF_TEXT'
  public $role_name;

  //! język - po polsku - patrz ElibriDictLanguageCode, np. 'polski'; NULL dla kodu spoza słownika
  public $language;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->role = ElibriXml::value($xml_fragment, "LanguageRole");
    $this->code = ElibriXml::value($xml_fragment, "LanguageCode");
    $this->role_name = ElibriSpec::name('LanguageRole', $this->role);
    $this->language = ElibriSpec::description('LanguageCode', $this->code);
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array("role" => $this->role, "role_name" => $this->role_name, "code" => $this->code, "language" => $this->language);
  }
}

//! Dodatkowe wartości liczbowe opisujące produkt
class ElibriExtent {

  //! rodzaj wartości (kod ONIX) - patrz ElibriDictExtentType
  public $type;

  //! wartość liczbowa
  public $value;

  //! jednostka, w której jest wyrażona watość (kod ONIX) - patrz ElibriDictExtentUnit
  public $unit;

  //! rodzaj wartości jako String, np. 'PAGE_COUNT'
  public $type_name;

  //! jednostka, jako String, np. 'PAGES'
  public $unit_name;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "ExtentType");
    $this->value = ElibriXml::value($xml_fragment, "ExtentValue");
    $this->unit = ElibriXml::value($xml_fragment, "ExtentUnit");

    $this->type_name = ElibriSpec::name('ExtentType', $this->type);
    $this->unit_name = ElibriSpec::name('ExtentUnit', $this->unit);
  }
}

//! Klasa abstrahująca kategorię, do której został przypisany produkt
class ElibriSubject {

  public $scheme_identifier;
  public $scheme_name;
  public $scheme_version;
  public $code;

  //! pierwszy opis kategorii (SubjectHeadingText) - patrz $heading_texts
  public $heading_text;

  //! wszystkie opisy kategorii (SubjectHeadingText), np. w kilku językach
  public $heading_texts = array();
  public $main_subject;
  public $is_thema;
  public $is_keyword;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->main_subject = ElibriXml::value($xml_fragment, "MainSubject");
    $this->scheme_identifier = ElibriXml::value($xml_fragment, "SubjectSchemeIdentifier");
    $this->scheme_name = ElibriXml::value($xml_fragment, "SubjectSchemeName");
    $this->scheme_version = ElibriXml::value($xml_fragment, "SubjectSchemeVersion");
    $this->code = ElibriXml::value($xml_fragment, "SubjectCode");
    $this->heading_texts = ElibriXml::values($xml_fragment, "SubjectHeadingText");
    $this->heading_text = count($this->heading_texts) > 0 ? $this->heading_texts[0] : NULL;
    $this->is_thema = in_array($this->scheme_identifier, array("93", "94", "95", "96", "97", "98", "99"), true);
    $this->is_keyword = ($this->scheme_identifier === ElibriDictSubjectSchemeIdentifier::KEYWORDS);
  }
}

//! Wiek czytelnika - od .. do
class ElibriAudienceRange {

  //! Tylko '18' - wiek czytelnika (kod ONIX) - patrz ElibriDictAudienceRangeQualifier
  public $qualifier;

  //! '03' lub '04'  (kod ONIX) - patrz ElibriDictAudienceRangePrecision
  public $precision;

  //! wartość (wiek)
  public $value;

  //! stała - tylko 'READING_AGE'
  public $precision_name;

  //! stała: 'FROM' albo 'TO'
  public $qulifier_name;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->qualifier = ElibriXml::value($xml_fragment, "AudienceRangeQualifier");
    $this->qulifier_name = ElibriSpec::name('AudienceRangeQualifier', $this->qualifier);
    $this->precision = ElibriXml::value($xml_fragment, "AudienceRangePrecision");
    $this->precision_name = ElibriSpec::name('AudienceRangePrecision', $this->precision);
    $this->value = ElibriXml::value($xml_fragment, "AudienceRangeValue");
  }
}

//! @brief Klasa reprezentuje teksty towarzyszące produktowi
class ElibriTextContent extends ElibriAnnotatedObject {

  //! ograniczenia w rozpowszechnianiu (kod ONIX) - w tej chwili '00' (bez ograniczeń) lub '04' (dla bibliotekarzy) - patrz ElibriDictContentAudience
  public $audience;

  //! rodzaj tekstu (kod ONIX) - patrz ElibriDictOtherTextType
  public $type;

  //! autor - tylko w przypadku recenzji
  public $author;

  //! treść
  public $text;

  //! treść w języku angielskim, jeśli wydawca podał ją obok tekstu podstawowego; inaczej NULL
  public $text_eng;

  //! rodzaj tekstu jako string, np. 'MAIN_DESCRIPTION'
  public $type_name;

  //! np. 'UNRESTRICTED', 'LIBRARIANS'
  public $audience_name;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    parent::__construct($xml_fragment);

    $this->type = ElibriXml::value($xml_fragment, "TextType");
    $this->type_name = ElibriSpec::name('OtherTextType', $this->type);

    $texts = ElibriXml::nodes($xml_fragment, "Text");
    foreach ($texts as $index => $text) {
      if ($index == 0) {
        $this->text = ElibriXml::text($text);
      } else if ($this->text_eng === NULL && $text->getAttribute("language") === "eng") {
        $this->text_eng = ElibriXml::text($text);
      }
    }
    $this->author = ElibriXml::value($xml_fragment, "TextAuthor");

    $this->audience = ElibriXml::value($xml_fragment, "ContentAudience");
    $this->audience_name = ElibriSpec::name('ContentAudience', $this->audience);
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return ElibriSpec::annotation($this) + array("text" => $this->text, "text_eng" => $this->text_eng);
  }
}

//! @brief Klasa reprezentuje pliki dołączone do produktu, np. okładka
class ElibriSupportingResource extends ElibriAnnotatedObject {

  //! rodzaj zawartości (kod ONIX) - patrz ElibriDictResourceContentType
  public $content_type;

  //! ograniczenia w rozpowszechnianiu (kod ONIX) - w tej chwili '00' (bez ograniczeń) lub '04' (dla bibliotekarzy) - patrz ElibriDictContentAudience
  public $audience;

  //! typ zawartości: audio, tekst, obrazek (kod ONIX) - patrz ElibriDictResourceMode
  public $mode;

  //! zawsze '02' - plik do ściągnięcia (kod ONIX) - patrz ElibriDictResourceForm
  public $form;

  //! URL z plikiem - do ściągnięcia
  public $link;

  //! md5 pliku, jeśli jest znane
  public $md5;

  //! wielkość pliku w bajtach, jako liczba, jeśli jest znana
  public $file_size;

  //! rodzaj zawartości - jako string, np. 'FRONT_COVER'
  public $content_type_name;

  //! np. 'UNRESTRICTED', 'LIBRARIANS'
  public $audience_name;

  //! rodzaj zawartości jako string, np. 'AUDIO'
  public $mode_name;

  //! zawsze 'DOWNLOADABLE_FILE'
  public $form_name;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    parent::__construct($xml_fragment);

    $this->content_type = ElibriXml::value($xml_fragment, "ResourceContentType");
    $this->content_type_name = ElibriSpec::name('ResourceContentType', $this->content_type);

    $this->audience = ElibriXml::value($xml_fragment, "ContentAudience");
    $this->audience_name = ElibriSpec::name('ContentAudience', $this->audience);

    $this->mode = ElibriXml::value($xml_fragment, "ResourceMode");
    $this->mode_name = ElibriSpec::name('ResourceMode', $this->mode);

    //dane pliku pochodzą z pierwszego ResourceVersion
    $version = ElibriXml::node($xml_fragment, "ResourceVersion");
    $this->form = ElibriXml::value($version, "ResourceForm");
    $this->form_name = ElibriSpec::name('ResourceForm', $this->form);
    $this->link = ElibriXml::value($version, "ResourceLink");
    $this->md5 = ElibriXml::selectValue($version, "ResourceVersionFeature", "ResourceVersionFeatureType",
                                        ElibriDictResourceVersionFeatureType::MD5_HASH_VALUE, "FeatureValue");
    $this->file_size = ElibriXml::number(ElibriXml::selectValue($version, "ResourceVersionFeature", "ResourceVersionFeatureType",
                                                               ElibriDictResourceVersionFeatureType::SIZE_IN_BYTES, "FeatureValue"));
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return ElibriSpec::annotation($this) + array(
      "content_type" => $this->content_type,
      "content_type_name" => $this->content_type_name,
      "mode" => $this->mode,
      "mode_name" => $this->mode_name,
      "form" => $this->form,
      "form_name" => $this->form_name,
      "link" => $this->link,
      "md5" => $this->md5,
      "file_size" => $this->file_size,
    );
  }

  //! Dane okładki w kształcie opisanym w specyfikacji parsera ONIX (pole front_cover)
  function to_front_cover_spec_array() {
    return ElibriSpec::annotation($this) + array("link" => $this->link, "md5" => $this->md5, "file_size" => $this->file_size);
  }
}

//! Klasa reprezentująca nazwę imprintu
class ElibriImprint {

  //! Nazwa imprintu
  public $name;

  //! numeryczne ID imprintu w systemie Elibri
  public $id;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->name = ElibriXml::value($xml_fragment, "ImprintName");
    $this->id = ElibriXml::number(ElibriXml::value($xml_fragment, "ImprintIdentifier/IDValue"));
  }
}

//! Klasa reprezentująca nazwę wydawnictwa
class ElibriPublisher {

  //! rola wydawnictwa - w tej chwili tylko '01' - główny wydawca (kod ONIX)
  public $role;

  //! nazwa wydawnictwa
  public $name;

  //! numeryczne ID wydawnictwa w systemie Elibri
  public $id;

  //! adres strony www wydawnictwa
  public $website;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {

    $this->role = ElibriXml::value($xml_fragment, "PublishingRole");
    $this->name = ElibriXml::value($xml_fragment, "PublisherName");
    $id = ElibriXml::value($xml_fragment, "PublisherIdentifier/IDValue");
    if ($id !== NULL) {
      $this->id = intval($id);
    }
    $this->website = ElibriXml::value($xml_fragment, "Website/WebsiteLink");
  }
}

class ElibriPublishingDate {

  public $role;
  public $format;
  public $date;

  public $format_name;

  //! data rozbita na części: array(rok, miesiąc, dzień), array(rok, miesiąc) albo array(rok); pusta tablica dla innych formatów daty
  public $parsed = array();

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->role = ElibriXml::value($xml_fragment, "PublishingDateRole");
    $date_element = ElibriXml::node($xml_fragment, "Date");
    if ($date_element) {
      //format daty jest w atrybucie dateformat, a gdy go nie ma - w elemencie DateFormat
      $this->format = ElibriXml::attribute($date_element, "dateformat");
      if ($this->format === NULL) {
        $this->format = ElibriXml::value($xml_fragment, "DateFormat");
      }
      $this->date = ElibriXml::text($date_element);
      $this->format_name = ElibriSpec::name('DateFormat', $this->format);

      $lengths = array(ElibriDictDateFormat::YYYYMMDD => array(4, 2, 2), ElibriDictDateFormat::YYYYMM => array(4, 2), ElibriDictDateFormat::YYYY => array(4));
      if (isset($lengths[$this->format])) {
        $start = 0;
        foreach ($lengths[$this->format] as $length) {
          if (strlen($this->date) >= $start + $length) {
            $this->parsed[] = substr($this->date, $start, $length);
          }
          $start += $length;
        }
      }
    }
  }

  public static function parseDate($date, $format) {
    switch ($format) {
      case 'YYYYMMDDTHHMM': return array(substr($date, 0, 4), substr($date,4,2), substr($date, 6, 2), substr($date, 9, 2), substr($date, 11, 2));
      case 'YYYYMMDD': return array(substr($date, 0, 4), substr($date,4,2), substr($date, 6, 2));
      case 'YYYYMM': return array(substr($date, 0, 4), substr($date, 4, 2));
      case 'YYYY': return array(substr($date, 0, 4));
    }
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array("format" => $this->format, "format_name" => $this->format_name, "date" => $this->date, "parsed" => $this->parsed);
  }

}

//! Identyfikator sieci, która ma wyłączność na sprzedaż produktu
class ElibriSalesOutletIdentifier {

  //! rodzaj identyfikatora (kod ONIX, lista 102), np. '03' - identyfikator z listy ONIX-a
  public $type;

  //! wartość identyfikatora, np. 'EMP'
  public $value;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "SalesOutletIDType");
    $this->value = ElibriXml::value($xml_fragment, "IDValue");
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array("type" => $this->type, "value" => $this->value);
  }
}

//! Informacja o restrykcji w sprzedaży, np. dwutygodniowej wyłączności w empiku
class ElibriSalesRestriction {

  //! Rodzaj wyłączności (kod ONIX) - patrz ElibriDictSalesRestrictionType (zawsze RETAILER_EXCLUSIVE = '04')
  public $type;

  //! Nazwa sieci, która posiada wyłączność; NULL, jeśli sieć jest wskazana tylko identyfikatorem ($outlet_identifier)
  public $outlet_name;

  //! Identyfikator sieci, która posiada wyłączność - instancja ElibriSalesOutletIdentifier albo NULL
  public $outlet_identifier;

  //! Data końca wyłączności, jako YYYYMMDD; NULL, jeśli wyłączność jest bezterminowa
  public $end_date;

  //! Data końca wyłączności, jako instancja DateTime; NULL, jeśli wyłączność jest bezterminowa
  public $end_date_as_datetime;

  //! Rodzaj wyłączności jako String - zawsze RETAILER_EXCLUSIVE
  public $type_name;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "SalesRestrictionType");
    $this->type_name = ElibriSpec::name('SalesRestrictionType', $this->type);
    $this->outlet_name = ElibriXml::value($xml_fragment, "SalesOutlet/SalesOutletName");
    $xidentifier = ElibriXml::node($xml_fragment, "SalesOutlet/SalesOutletIdentifier");
    if ($xidentifier) {
      $this->outlet_identifier = new ElibriSalesOutletIdentifier($xidentifier);
    }
    $this->end_date = ElibriXml::value($xml_fragment, "EndDate");
    $this->end_date_as_datetime = ElibriDate::fromOnix($this->end_date);
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array(
      "type" => $this->type,
      "type_name" => $this->type_name,
      "outlet_name" => $this->outlet_name,
      "outlet_identifier" => ElibriSpec::optional($this->outlet_identifier),
      "end_date" => $this->end_date,
    );
  }
}

//! Licencja, na której udostępniony jest produkt, np. Creative Commons
class ElibriEpubLicense {

  //! nazwa licencji, np. 'CC BY 4.0'
  public $name;

  //! link do treści licencji
  public $link;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->name = ElibriXml::value($xml_fragment, "EpubLicenseName");
    $this->link = ElibriXml::value($xml_fragment, "EpubLicenseExpression/EpubLicenseExpressionLink");
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array("name" => $this->name, "link" => $this->link);
  }
}


//! Klasa reprezentująca informację o fragmencie utworu (produkty cyfrowe)
class ElibriExcerptInfo {
  //! wielkość pliku w bajtach
  public $file_size;

  //! rodzaj pliku, przybiera następujące wartości: mobi_excerpt, epub_excerpt, pdf_excerpt, mp3_excerpt
  public $file_type;

  //! numeryczne id pliku w elibri; NULL dla pliku przechowywanego na innym serwerze
  public $id;

  //! md5 pliku
  public $md5;

  //! data ostatniej zmiany pliku
  public $updated_at;

  //! link do pliku
  public $link;

  function __construct($node) {
    $this->md5 = ElibriXml::selectValue($node, "ResourceVersionFeature", "ResourceVersionFeatureType",
                                        ElibriDictResourceVersionFeatureType::MD5_HASH_VALUE, "FeatureValue");
    $this->file_size = ElibriXml::selectValue($node, "ResourceVersionFeature", "ResourceVersionFeatureType",
                                              ElibriDictResourceVersionFeatureType::SIZE_IN_BYTES, "FeatureValue");

    $this->link = ElibriXml::value($node, "ResourceLink");
    $parts = explode(".", (string) $this->link);
    $this->file_type = end($parts) . "_excerpt";

    //id pliku jest piątą częścią linku, np. https://www.elibri.com.pl/excerpt/366213/...
    $parts = explode("/", (string) $this->link);
    if (isset($parts[4]) && ElibriXml::number($parts[4]) !== NULL) {
      $this->id = $parts[4];
    }

    $this->updated_at = ElibriDate::timestampFromOnix(
      ElibriXml::selectValue($node, "ContentDate", "ContentDateRole", ElibriDictContentDateRole::LAST_UPDATED, "Date"), "UTC");
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array(
      "id" => ElibriXml::number($this->id),
      "file_type" => $this->file_type,
      "file_size" => ElibriXml::number($this->file_size),
      "md5" => $this->md5,
      "link" => $this->link,
      "updated_at" => ElibriSpec::fileDate($this->updated_at),
    );
  }
}

//! Klasa reprezentująca informację o plikach master (produkty cyfrowe)
class ElibriFileInfo {
  //! wielkość pliku w bajtach
  public $file_size;

  //! rodzaj pliku, przybiera następujące wartości: mobi, epub, pdf, mp3_in_zip
  public $file_type;

  //! numeryczne id pliku w elibri
  public $id;

  //! md5 pliku
  public $md5;

  //! data ostatniej zmiany pliku
  public $updated_at;

  function __construct($node) {

    $link = ElibriXml::value($node, "ResourceFileLink");
    if ($link !== NULL) {
      $parts = explode(".", $link);
      $ext = end($parts);
      $this->file_type = ($ext == "zip") ? "mp3_in_zip" : $ext;
    }

    $this->md5 = ElibriXml::selectValue($node, "ResourceFileFeature", "ResourceFileFeatureType",
                                        ElibriDictResourceFileFeatureType::MD5, "ResourceFileFeatureValue");
    $this->file_size = ElibriXml::selectValue($node, "ResourceFileFeature", "ResourceFileFeatureType",
                                              ElibriDictResourceFileFeatureType::EXACT_FILE_SIZE, "ResourceFileFeatureValue");
    $this->id = ElibriXml::selectValue($node, "ResourceIdentifier", "ResourceIDType", ElibriDictResourceIDType::PROPRIETARY, "IDValue");

    $this->updated_at = ElibriDate::timestampFromOnix(
      ElibriXml::selectValue($node, "ResourceFileDate", "ResourceFileDateRole", ElibriDictContentDateRole::LAST_UPDATED, "Date"), "UTC");
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array(
      "id" => ElibriXml::number($this->id),
      "file_type" => $this->file_type,
      "file_size" => ElibriXml::number($this->file_size),
      "md5" => $this->md5,
      "updated_at" => ElibriSpec::fileDate($this->updated_at),
    );
  }
}


class ElibriRelatedProduct {

  public $relation_code;
  public $identifiers = array();
  public $isbn13;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->relation_code = ElibriXml::value($xml_fragment, "ProductRelationCode");

    foreach (ElibriXml::nodes($xml_fragment, "ProductIdentifier") as $prid) {
      $pid = new ElibriProductIdentifier($prid);
      $this->identifiers[] = $pid;
    }

    foreach ($this->identifiers as $rid) {
      if ($rid->identifier_type == "ISBN13") {
        $this->isbn13=$rid->value;
      }
    }
  }
}

//! Klasa reprezentuje cenę książki w kanale dystrybucji
//! Cena produktu
class ElibriPrice {

  public $type;
  public $type_name;

  //! czyja to cena (kod ONIX) - patrz ElibriDictPriceQualifier, np. '05' - cena detaliczna, '10' - cena dla bibliotek; NULL, jeśli nie podano
  public $qualifier;
  public $minimum_order_quantity;
  public $amount;
  public $currency_code;
  public $printed_on_product;
  public $printed_on_product_name;

  //! miejsce, w którym cena jest wydrukowana na produkcie (kod ONIX, lista 142), np. '00' - nieokreślone
  public $position_on_product;
  public $tax_type;
  public $tax_rate_percent;
  public $vat;
  public $price_date_type;
  public $price_date_value;

  //! rodzaj podatku dokładnie tak, jak w ONIX-ie, np. '01' - $tax_type zawiera ten kod jako liczbę
  private $tax_type_code;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "PriceType");
    $this->type_name = ElibriSpec::name('PriceTypeCode', $this->type);
    $this->qualifier = ElibriXml::value($xml_fragment, "PriceQualifier");
    $minimum_order_quantity = ElibriXml::value($xml_fragment, "MinimumOrderQuantity");
    if ($minimum_order_quantity !== NULL) {
      $this->minimum_order_quantity = intval($minimum_order_quantity);
    }
    $amount = ElibriXml::number(ElibriXml::value($xml_fragment, "PriceAmount"));
    if ($amount !== NULL) {
      $this->amount = floatval($amount);
    }
    $price_date = ElibriXml::node($xml_fragment, "PriceDate");
    if ($price_date) {
      $this->price_date_type = ElibriXml::value($price_date, "PriceDateRole");
      $this->price_date_value = ElibriDate::fromOnix(ElibriXml::value($price_date, "Date"));
    }

    $this->tax_type_code = ElibriXml::value($xml_fragment, "Tax/TaxType");
    if ($this->tax_type_code !== NULL) {
      $this->tax_type = intval($this->tax_type_code);
    }
    $this->tax_rate_percent = ElibriXml::number(ElibriXml::value($xml_fragment, "Tax/TaxRatePercent"));

    if ($this->tax_type_code === ElibriDictTaxType::VAT) {
      $this->vat = $this->tax_rate_percent;
    }

    $this->currency_code = ElibriXml::value($xml_fragment, "CurrencyCode");
    $this->printed_on_product = ElibriXml::value($xml_fragment, "PrintedOnProduct");
    $this->printed_on_product_name = ElibriSpec::name('PricePrintedOnProduct', $this->printed_on_product);
    $this->position_on_product = ElibriXml::value($xml_fragment, "PositionOnProduct");

  }

  //! czy jest to cena detaliczna brutto (cena okładkowa) - sugerowana cena z podatkiem, bez wskazania odbiorcy albo dla konsumenta
  function is_consumer_price() {
    return ($this->type === ElibriDictPriceTypeCode::RRP_WITH_TAX) &&
           ($this->qualifier === NULL || $this->qualifier === ElibriDictPriceQualifier::CONSUMER_PRICE);
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array(
      "type" => $this->type,
      "type_name" => $this->type_name,
      "qualifier" => $this->qualifier,
      "amount" => $this->amount,
      "tax_type" => $this->tax_type_code,
      "vat" => $this->vat,
      "currency_code" => $this->currency_code,
      "printed_on_product" => $this->printed_on_product,
      "printed_on_product_name" => $this->printed_on_product_name,
      "position_on_product" => $this->position_on_product,
      "price_date_type" => $this->price_date_type,
      "price_date_value" => ElibriSpec::date($this->price_date_value),
    );
  }
}


//! Klasa reprezentująca identyfikator dostawcy
class ElibriSupplierIdentifier {

  public $type;
  public $type_name;
  public $value;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->type = ElibriXml::value($xml_fragment, "SupplierIDType");
    $this->type_name = ElibriXml::value($xml_fragment, "IDTypeName");
    $this->value = ElibriXml::value($xml_fragment, "IDValue");
  }
}

//! Klasa reprezentująca dostawcę
class ElibriSupplier {

  public $role;

  //! rola dostawcy jako String, np. 'WHOLESALER' - patrz ElibriDictSupplierRole
  public $role_name;

  //! rola dostawcy opisowo, po polsku
  public $role_description;
  public $identifiers = array();

  //! NIP dostawcy - wartość pierwszego identyfikatora
  public $vat_id;
  public $name;

  /** @deprecated literówka w nazwie pola - użyj $telephone_number */
  public $telephone_numer;
  public $telephone_number;
  public $email_address;
  public $website;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->role = ElibriXml::value($xml_fragment, "SupplierRole");
    $this->role_name = ElibriSpec::name('SupplierRole', $this->role);
    $this->role_description = ElibriSpec::description('SupplierRole', $this->role);

    foreach (ElibriXml::nodes($xml_fragment, "SupplierIdentifier") as $xsupid) {
      $this->identifiers[] = new ElibriSupplierIdentifier($xsupid);
    }
    if (count($this->identifiers) > 0) {
      $this->vat_id = $this->identifiers[0]->value;
    }

    $this->name =  ElibriXml::value($xml_fragment, "SupplierName");
    $this->telephone_number = ElibriXml::value($xml_fragment, "TelephoneNumber");
    $this->telephone_numer = $this->telephone_number;
    $this->email_address =  ElibriXml::value($xml_fragment, "EmailAddress");
    $this->website = ElibriXml::value($xml_fragment, "Website/WebsiteLink");
  }

  function nip() {
    foreach ($this->identifiers as $id)
      if ($id->type_name=='NIP') return $id->value;
    return NULL;
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array(
      "role" => $this->role,
      "role_name" => $this->role_name,
      "role_description" => $this->role_description,
      "vat_id" => $this->vat_id,
      "name" => $this->name,
      "website" => $this->website,
    );
  }
}

class ElibriSupplyDetail {

  public $relation_code;
  public $supplier;
  public $product_availability;
  public $supplier_own_coding;

  //! Jedna z wartości ElibriDictProductAvailabilityType
  public $product_availability_name;
  public $pack_quantity;

  //! Ceny produktu - lista instancji ElibriPrice, pusta jeśli dostawca nie podał ceny
  public $prices = array();

  //! Informacja o stanie magazynowym produktu
  public $on_hand;

  //! Dokładność informacji o stanie magazynowym
  public $proximity;

  //! Dokładność informacje o stanie magazynowym w postaci tekstu
  public $proximity_name;

  //! Powód braku ceny (kod ONIX) - patrz ElibriDictUnpricedItemType, np. '01' - produkt bezpłatny (książki w otwartym dostępie)
  public $unpriced_item_type;

  //! dokładność informacji o stanie magazynowym dokładnie tak, jak w ONIX-ie, np. '07' - $proximity zawiera ten kod jako liczbę
  private $proximity_code;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $xsupplier = ElibriXml::node($xml_fragment, "Supplier");
    if ($xsupplier) {
      $this->supplier = new ElibriSupplier($xsupplier);
    }

    $this->product_availability = ElibriXml::value($xml_fragment, "ProductAvailability");
    $this->product_availability_name = ElibriSpec::name('ProductAvailabilityType', $this->product_availability);

    $this->supplier_own_coding = ElibriXml::value($xml_fragment, "SupplierOwnCoding/SupplierCodeValue");

    $on_hand = ElibriXml::value($xml_fragment, "Stock/OnHand");
    if ($on_hand !== NULL) {
      $this->on_hand = intval($on_hand);
    }

    $this->proximity_code = ElibriXml::value($xml_fragment, "Stock/Proximity");
    if ($this->proximity_code !== NULL) {
      $this->proximity = intval($this->proximity_code);
      $this->proximity_name = ElibriSpec::name('Proximity', $this->proximity_code);
    }

    $pack_quantity = ElibriXml::value($xml_fragment, "PackQuantity");
    if ($pack_quantity !== NULL) {
      $this->pack_quantity = intval($pack_quantity);
    }

    $this->unpriced_item_type = ElibriXml::value($xml_fragment, "UnpricedItemType");

    foreach (ElibriXml::nodes($xml_fragment, "Price") as $elem) {
      $this->prices[] = new ElibriPrice($elem);
    }
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array(
      "supplier" => ElibriSpec::optional($this->supplier),
      "product_availability" => $this->product_availability,
      "product_availability_name" => $this->product_availability_name,
      "supplier_own_coding" => $this->supplier_own_coding,
      "on_hand" => $this->on_hand,
      "proximity" => $this->proximity_code,
      "proximity_name" => $this->proximity_name,
      "pack_quantity" => $this->pack_quantity,
      "unpriced_item_type" => $this->unpriced_item_type,
      "prices" => ElibriSpec::all($this->prices),
    );
  }
}

//! Klasa reprezentująca dane osoby wysyłającej z nagłówka ONIX
class ElibriSender {

  //! Nadawca wiadomości
  public $sender_name;

  //! Osoba kontaktowa
  public $contact_name;

  //! E-mail kontaktowy
  public $email_address;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    $this->sender_name = ElibriXml::value($xml_fragment, "SenderName");
    $this->contact_name = ElibriXml::value($xml_fragment, "ContactName");
    $this->email_address = ElibriXml::value($xml_fragment, "EmailAddress");
  }

}

//! Klasa reprezentująca dane nagłówka ONIX
class ElibriHeader {

  //! Data i czas wygenerowania wiadomości
  public $sent_date_time;

  //! instancja ElibriSender
  public $sender;

  //! Konstruuj obiekt na bazie fragmentu xml-a
  function __construct($xml_fragment) {
    if ($xml_fragment instanceof DOMNodeList) {
      $xml_fragment = $xml_fragment->item(0);
    }
    $this->sender = new ElibriSender(ElibriXml::node($xml_fragment, "Sender"));
    $this->sent_date_time = ElibriXml::value($xml_fragment, "SentDateTime");
  }

  //! Dane w kształcie opisanym w specyfikacji parsera ONIX - patrz ElibriOnixMessage::to_spec_array()
  function to_spec_array() {
    return array("sent_date_time" => $this->sent_date_time, "sender" => array("sender_name" => $this->sender->sender_name));
  }
}
