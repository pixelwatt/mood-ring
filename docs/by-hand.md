# Checked by hand

What no machine here can check. Each row says what to look at, where, and what it should show. Add a row when a brief finds such a check, and write down the date and the versions when someone does it.

| What to look at | Where | What it should show | Why a test does not | Last done |
| --- | --- | --- | --- | --- |
| Method's copy of Mood Ring, with Method as the active theme | A site with Method, once it bundles Mood Ring, and one other product with an older copy, then with a newer one. Open a screen of the other product and read the address of `mood-ring.css` in the page's source | The address is in the folder of the newer copy, both times. No notice from Mood Ring with `WP_DEBUG` and error display on | Method does not bundle Mood Ring yet. A fixture theme stands in for it in `npm run test:loader` | Not yet |
| The plugin file editor, on a product that announces its copy on `init` | Any site that can reach its own address, which a local site in a container cannot. Tools, Plugin File Editor: change a comment in the active product's main file and save | "File edited successfully.", with no notice from Mood Ring in the editor's message | `npm run test:loader` sends the request that the editor sends, with the key and the nonce WordPress asks for. It does not press the button | Not yet |
