# Product inbox

Drop product photos here. Claude Code turns each folder into a **draft** product on the live
site, for you to review and publish. Full details: docs/PRODUCT_INBOX.md.

Only this README, `defaults.md` and `_template/` are in git. Everything else in this folder
(your photos, drafts, finished folders) stays on your computer.

## Add a product (3 steps)

1. Make a folder with a short name in lowercase with dashes, for example:

   ```
   product-inbox/
     brown-dress-belt/
       IMG_1201.jpg
       IMG_1202.jpg
       product.md      <- copy of _template/product.md (optional, but helps)
   ```

   - One folder = one product. Put all its photos in it (any names, JPG/PNG/WebP, at least 300 px;
     ideally 1500 px+, in daylight or a softbox).
   - With no product.md, the folder name is used as the basic name ("brown-dress-belt").

2. In VS Code, open Claude Code and type **`/add-products`**.

3. Open each link it gives you (Admin → Products → the draft), check the text, price and MOQ, approve
   the images, and click **Publish**.

## What Claude writes into each folder

| File | What it is |
| --- | --- |
| `draft.json` | The product: title, descriptions, specs, SEO, price, MOQ, image list. You can edit it before it is sent. |
| `research.md` | Sources, keyword ideas and how price/MOQ were chosen. |
| `final/` | The images that are uploaded, in order (01 = main image). |
| `pushed.json` | Written after upload. The folder then moves to `_done/`. |

## Rules

- Never put passwords, customer data or other people's photos here.
- A folder is only uploaded once. To upload it again, give it a new SKU in `draft.json`.
- Nothing here can change or delete a product that is already on the site.
