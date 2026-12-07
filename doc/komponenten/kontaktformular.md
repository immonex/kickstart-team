# Kontaktformular

Das Add-on bringt ein **einheitliches** Kontaktformular mit, das sowohl für objektbezogene Anfragen in den Immobilien-Detailseiten als auch für die allgemeine Kontaktaufnahme mit bestimmten [Ansprechpartnern](kontaktpersonen-details) oder [Immobilienmakler-Agenturen](agentur-details) verwendet werden kann.

Der Fokus hierbei liegt auf einer möglichst einfachen Übermittlung von **Erstanfragen**. Der Formularumfang wurde deswegen in der Standardkonfiguration mit nur vier Eingabefeldern sehr kompakt gestaltet.

!> Das Anfrage-/Kontaktformular dient im Regelfall **nicht** dem direkten Abschluss von Maklerverträgen. Hierfür sind **nach** der initialen Kontaktaufnahme weitere Schritte erforderlich.

Das Formular enthält zudem einen ogligatorischen [Datenschutzhinweis](../schnellstart/einrichtung?id=datenschutzhinweis) inkl. Link zur Datenschutzerklärung, die Teil jeder gewerblichen WP-Website ist (***Einstellungen → Datenschutz*** im Backend).

Eine Bestätigung oder Einwilligung des Formularnutzers in Bezug auf die Verarbeitung der übermittelten Daten (per Checkbox o. ä.) ist **nicht** erforderlich. Für **Sonderfälle**, in denen das Formular bspw. als Teil eines „erweiterten Workflows“ eingesetzt wird, kann aber in den Optionen ein [separater Text](../schnellstart/einrichtung?id=obligatorischer-einwilligungstext) hinterlegt werden, dessen explizite Bestätigung Voraussetzung für die Übermittlung der Formulardaten ist.

Dieser könnte bspw. Hinweise zu den AGB oder einen Link zur [Widerrufsbelehrung](../schnellstart/einrichtung?id=seite-der-widerrufsbelehrung) enthalten. In diesem Zusammenhang können auch die Anpassung der [Beschriftung des Absende-Buttons](../schnellstart/einrichtung?id=absende-button-text) sowie [Dateianhänge](../schnellstart/einrichtung?id=anh%c3%a4nge-pdf) bei den Bestätigungsmails relevant sein.

Die Grundeinstellungen bezüglich Formularumfang und Mailversand/-inhalten werden in den [Plugin-Optionen](../schnellstart/einrichtung#Kontaktformular) vorgenommen.

## Widget

Wird das Formular in einem Widget aktiviert, das bspw. in einem Sidebar-Bereich der Immobilien-Detailseiten eingebunden ist, wird automatisch der entsprechende Objekttitel im Nachrichtenfeld übernommen. Dieser ist – neben der ID, Objektnummer, URL sowie einem optionalen **OpenImmo-Feedback-Anhang** für die weitere (automatisierte) Verarbeitung – nach dem Absenden auch in den Anfragemails enthalten.

![Kontaktformular in einem Widget](../assets/scst-contact-form-widget-1.png)

Per Widget-Einstellung (*Kontaktformular-Umfang*) kann eine erweiterte Variante des Kontaktformulars mit zusätzlichen Pflichtfeldern aktiviert werden, sofern diese nicht ohnehin schon in den [Plugin-Optionen](../schnellstart/einrichtung#Erweitertes-Formular) voreingestellt wurde. (Bei Widgets, die via Shortcode eingebunden werden, kann hierfür das Attribut `contact_form_scope` mit dem Wert *extended* verwendet werden.)

![erweitertes Kontaktformular](../assets/scst-contact-form-widget-2.png)

## Detailansicht

Hier ein Beispiel der Formulareinbindung in einer [Kontaktpersonen-Detailseite](kontaktpersonen-details):

![Kontaktformular in einer Kontaktpersonen-Detailansicht](../assets/scst-contact-form-agent-details-1.png)

Auch hier gilt: Eine **erweiterte Formular-Variante** kann in den [Plugin-Optionen](../schnellstart/einrichtung#erweitertes-formular) aktiviert werden. Zudem besteht die Möglichkeit (in Sonderfällen) zusätzliche, **benutzerdefinierte** Formularelemente über den Filter-Hook [`inx_team_contact_form_fields`](../anpassung-erweiterung/filter-inx-team-contact-form-fields) zu ergänzen oder vorhandene Elemente individuell anzupassen.

## Mailversand

### Empfänger

Die per Formular übermittelten Daten werden – abhängig von der Art der Rahmenseite (Objekt-, Makler- oder Agenturdetails) – an die Mailadressen der jeweiligen Kontaktperson(en) gesendet. Fallback- und CC-Adressen können in den [Plugin-Optionen](../schnellstart/einrichtung#kontaktformular-mails) festgelegt werden.

Zusätzlich kann (optional) auch der Versand von [Eingangsbestätigungen](../schnellstart/einrichtung#eingangsbestätigungsmails) aktiviert werden, die an die Absenderadressen gesendet werden.

### Inhalte / HTML-Mails

Sowohl bei den regulären Formularmails als auch bei den Eingangsbestätigungen ist ein Versand in Form **HTML-formatierter Nachrichten**<sup>1</sup> möglich. Die Mailinhalte können hierbei in den zugehörigen Formularfeldern der Plugin-Optionen hinterlegt werden, wobei hier auch Variablen und Abfragen auf Basis der [PHP-Template-Engine Twig](https://twig.symfony.com/) unterstützt werden.

### OpenImmo Feedback XML

Bei Anfragen, die sich auf eine bestimmte Immobilie beziehen (Formular innerhalb einer Objekt-Detailansicht) werden Mailanhänge im **OpenImmo-Feedback-XML-Format** unterstützt, mit denen bspw. eine automatisierte Verarbeitung der Daten in einer externen Immobilienmakler-Softwarelösung realisiert werden kann.

Beim [OpenImmo-Import](../systemvoraussetzungen#datenimport-openimmo-xml) wird hierfür in der Regel eine spezielle *Feedback-Mailadresse* übertragen, die automatisch als Empfängeradresse übernommen wird.

### Spamschutz

Um Spammern und Bots das Leben so schwer wie möglich zu machen, sind alle Kontaktformulare gem. Standardvorgabe sowohl mit *Honeypot-Feldern* als auch mit einer Zeitprüfung geschützt: Bei einem zu schnellen Absenden der Formularinhalte unmittelbar nach dem Laden der Seite erfolgt kein Mailversand und keine weitere Verarbeitung.

Darüber hinaus können die Kontaktformulare (zusätzlich) auch mit der *CAPTCHA-Alternative* [Cloudflare Turnstile](https://www.cloudflare.com/de-de/application-services/products/turnstile/) abgesichert werden.

Die Spamschutz-Einstellungen können in den [Add-on-Optionen](../schnellstart/einrichtung?id=spamschutz) angepasst werden.

## Gespeicherte Anfragen

Ist die Option *[Anfragen speichern](../schnellstart/einrichtung?id=anfragen-speichern)* (***immonex → Einstellungen → Team <sup>ADD-ON</sup> → Kontaktformular***) aktiviert, sind die via Kontaktformular übermittelten Nachrichten inkl. der zugehörigen Kontakt- und Objektdaten im WP-Backend unter ***immonex → Anfragen*** verfügbar.

!> Bei Anfragen, die in der Liste mit einem ⚠️ vor dem Titel markiert sind, ist ein Problem im Zusammenhang mit dem Mailversand aufgetreten, d. h. dieses wurden möglicherweise nicht per Mail übermittelt.

![Immobilien-Anfragenliste im WP-Backend](../assets/scst-immobilien-anfragen-im-wordpress-backend.webp)

---

<sup>1</sup> Beim Versand von HTML-Mails kommt ein **Rahmentemplate** zum Einsatz, das neben einem Abschnitt für die eigentlichen, per Formular übermittelten Inhalte auch Bereiche für die Einbettung eines Logos sowie einer Signatur enthält. Eine alternative, benutzerdefinierte Rahmenvorlage kann per Filterfunktion (Hook: [`immonex-kickstart-team_html_mail_twig_template_file`](../anpassung-erweiterung/immonex-kickstart-team-html-mail-twig-template-file)) definiert werden.