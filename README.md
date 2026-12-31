# Words for Paymenter

Every word of your shop, in your own way, in every language, without opening a file.

<!-- cover -->
![Words for Paymenter: every word of your shop, your way](art/cover.png)
<!-- /cover -->

- **Change any word.** Type what you read in the shop, press *Change*, write your own. It is there at once. Leave it empty and the old word is back.
- **No half translated shop.** Paymenter leaves about 140 lines in English inside its Arabic, and about as many in Spanish, French and Chinese: passkeys, coupons, refunds, upgrades. They are filled here.
- **Russian.** Paymenter has none. All 590 lines are here.
- **Chinese** in simplified signs, or traditional as Paymenter writes it. You choose.
- **Right numbers.** 3 months and 12 months are different words in Arabic and Russian. Paymenter counts them the English way, this does not.
- **Other extensions too.** The words of every extension that brings its own languages can be changed in the same place.

When a later Paymenter brings a missing word itself, its word is taken. Yours always stays on top. Nothing in Paymenter's files is changed.

<!-- pictures -->
## In pictures

### Every word of your shop

Type what you read in the shop, press Change, write your own.

![The list of words](art/page.webp)

### Change a word

It is there at once. Leave it empty and the old word is back.

![The dialog to change a word](art/change.webp)

<!-- /pictures -->

## Set it up

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install words` on the command line. By hand:
<!-- /way -->

Put the folder `BloxentWords` into `extensions/Others`, turn it on under **Extensions**, and open **Words** in the admin area. Whoever may change words needs the right *Change the words of the shop*.

What you cannot do by mistake: lose a place such as `:name` where the shop writes a real value, or put HTML into a word.

## Not in it

Names of products, news and letters are written where you made them. The admin area of Paymenter is in English in its own code, no extension can reach those words.

Tried with Paymenter 1.6.3. Not tried: words that other makers' themes bring themselves.

## Tests

`tests/run.sh <container>` runs them in a local Paymenter in Docker. `build.py` makes the files in `words/`.

Bloxent by Zrzur. See `LICENSE`.
