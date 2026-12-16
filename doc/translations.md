# Languages and translations

Choose the site’s default language in Administration. Members can choose a language in their profile settings. When a translation is missing, the site falls back to English.

## Fix a translation

1. Find the English key in [the English catalogue](../lang/en/messages.php). Search for the key in `src/Views` to see whether it appears in a button, a heading or a full sentence.
2. Edit the same key in `lang/<code>/messages.php`. Keep substitutions such as `:count` and `:name` intact. For a new locale, register its native name in [languages.php](../config/languages.php).
3. From a source checkout, run `python tests/translations.py --write-coverage`. The check compares placeholders and looks for duplicate keys. Commit the table when the totals change.
4. Read the result in context. Try a short name and a long one, a count of one and a larger count, and a narrow screen. Check mixed-direction text around usernames.

The table counts matching keys. It cannot tell whether a sentence sounds natural, whether a translation still contains English or whether a button fits. Leave a key out until you have a translation you would use.

## Resource coverage

| Code | Language | Translated keys |
| --- | --- | ---: |
| ar | العربية | 892/1184 |
| ast | Asturianu | 160/1184 |
| az | Azərbaycanca | 160/1184 |
| be | Беларуская | 160/1184 |
| bg | Български | 160/1184 |
| br | Brezhoneg | 142/1184 |
| bs | Bosanski | 160/1184 |
| ca | Català | 175/1184 |
| cnr | Crnogorski | 160/1184 |
| co | Corsu | 142/1184 |
| crh | Qırımtatarca | 142/1184 |
| cs | Čeština | 210/1184 |
| cy | Cymraeg | 160/1184 |
| da | Dansk | 639/1184 |
| de | Deutsch | 639/1184 |
| dsb | Dolnoserbšćina | 142/1184 |
| el | Ελληνικά | 639/1184 |
| en | English | 1184/1184 |
| es | Español | 905/1184 |
| et | Eesti | 160/1184 |
| eu | Euskara | 160/1184 |
| fi | Suomi | 639/1184 |
| fo | Føroyskt | 160/1184 |
| fr | Français | 905/1184 |
| fur | Furlan | 142/1184 |
| fy | Frysk | 160/1184 |
| ga | Gaeilge | 160/1184 |
| gd | Gàidhlig | 160/1184 |
| gl | Galego | 175/1184 |
| hi | हिन्दी | 626/1184 |
| hr | Hrvatski | 160/1184 |
| hsb | Hornjoserbšćina | 142/1184 |
| hu | Magyar | 160/1184 |
| hy | Հայերեն | 160/1184 |
| id | Bahasa Indonesia | 197/1184 |
| is | Íslenska | 160/1184 |
| it | Italiano | 639/1184 |
| ja | 日本語 | 626/1184 |
| ka | ქართული | 160/1184 |
| kk | Қазақша | 160/1184 |
| ko | 한국어 | 197/1184 |
| la | Latina | 142/1184 |
| lb | Lëtzebuergesch | 160/1184 |
| lt | Lietuvių | 160/1184 |
| lv | Latviešu | 160/1184 |
| mk | Македонски | 160/1184 |
| mt | Malti | 160/1184 |
| mwl | Mirandés | 142/1184 |
| nl | Nederlands | 639/1184 |
| nn | Norsk nynorsk | 160/1184 |
| no | Norsk bokmål | 639/1184 |
| oc | Occitan | 160/1184 |
| pl | Polski | 210/1184 |
| pt | Português (Portugal) | 1184/1184 |
| rm | Rumantsch | 142/1184 |
| ro | Română | 210/1184 |
| rom | Romani | 142/1184 |
| ru | Русский | 210/1184 |
| sc | Sardu | 142/1184 |
| sco | Scots | 142/1184 |
| se | Davvisámegiella | 142/1184 |
| sk | Slovenčina | 160/1184 |
| sl | Slovenščina | 160/1184 |
| sq | Shqip | 160/1184 |
| sr | Српски | 160/1184 |
| sr-latn | Srpski (latinica) | 160/1184 |
| sv | Svenska | 639/1184 |
| tr | Türkçe | 210/1184 |
| tt | Татарча | 160/1184 |
| uk | Українська | 640/1184 |
| vi | Tiếng Việt | 197/1184 |
| yi | ייִדיש | 142/1184 |
| zh-hans | 简体中文 | 626/1184 |
| zh-hant | 繁體中文 | 626/1184 |
