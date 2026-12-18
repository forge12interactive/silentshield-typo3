..  include:: /Includes.rst.txt

..  _start:

============
SilentShield
============

:Extension key:
    silentshield

:Package name:
    forge12interactive/silentshield-typo3

:Version:
    |release|

:Language:
    en

:Author:
    Forge12 Interactive

:License:
    GPL-2.0-or-later

:Rendered:
    |today|

SilentShield protects EXT:form forms from bots without a puzzle for visitors:
a small widget measures behaviour in the browser, and the extension checks the
result on the server when the form is submitted.

..  contents:: Table of contents
    :local:
    :depth: 1

Requirements
============

*   TYPO3 12.4, 13.4 or 14.3 with EXT:form (PHP 8.1 or newer; TYPO3 13 and 14
    need PHP 8.2 or newer)
*   A SilentShield account with a site key and a server secret
    (see `silentshield.io <https://silentshield.io>`__)

Installation
============

Install the extension with Composer:

..  code-block:: bash

    composer require forge12interactive/silentshield-typo3

The PHP SDK ``forge12interactive/silentshield-sdk`` is installed as a
dependency. Then activate the extension in the Extension Manager (classic
installations) or run ``vendor/bin/typo3 extension:setup``.

Configuration
=============

Open :guilabel:`Admin Tools > Settings > Extension Configuration > silentshield`
and enter:

*   **Site key**: the public key of your site in the SilentShield console.
*   **Server secret**: the secret used for the server-side check. Keep it
    private. It can also be provided through the environment variable
    ``SILENTSHIELD_SERVER_SECRET``.
*   **API endpoint**: default, EU or your own address.
*   **Mode**: ``enforce`` rejects submissions of detected bots, ``observe``
    only records the verdict.
*   **API outage behaviour**: by default the form keeps working
    (fail-open) if the SilentShield API cannot be reached.

On TYPO3 13 and 14 you can also include the site set "SilentShield"
(``forge12/silentshield``) and override the values per site in the site settings.
Without a site key no widget is rendered.

The status report in :guilabel:`System > Reports` shows whether the SDK, site
key, server secret and API address are set up.

Use in forms
============

#.  Open a form in the form editor.
#.  Add the element :guilabel:`SilentShield` (group "Custom") to the form.
#.  Save the form. The element attaches its own validator, so it cannot be
    removed by accident and the verdict is bound to exactly this form.

The widget is loaded through the AssetCollector with the CSP nonce. If the
frontend content security policy is active, the extension allows the configured
API origin in ``script-src`` and ``connect-src`` and ``worker-src 'self' blob:``.

More information
================

Full documentation, the API reference and troubleshooting are available at
`silentshield.io/docs <https://silentshield.io/docs>`__. Bugs and questions:
`GitHub issues <https://github.com/forge12interactive/silentshield-typo3/issues>`__.
