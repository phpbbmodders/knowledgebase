# Moving from Kailey's Knowledge Base (`kinerity/knowledgebase`)

This extension can import a board's knowledge base from the
`kinerity/knowledgebase` extension (also published as Crizz0's
`knowledgebase` fork; version 1.2.1 is the one tested, and 1.0.x and 1.1.x
boards are handled too). You start the import yourself, on a page in the
Administration Control Panel, and it brings your categories, articles and
permissions across. Nothing has to be converted by hand.

This extension only reads the data of Kailey's Knowledge Base; it never changes
or removes its tables. When you start the import, it copies those tables
to working tables, `kb_kinerity_articles`, `kb_kinerity_categories` and
`kb_kinerity_article_category`, and imports from those into its own tables
(`pmkb_*`). Kailey's Knowledge Base stays installed until you remove it yourself (step 8).

## Steps

1. Back up the database.
2. In the Administration Control Panel go to **Customise → Manage extensions**
   and **Disable** `Knowledge Base` (Kailey's). Do not use *Delete data*: that
   removes its tables, and with them everything there is to import. This
   extension refuses to enable while Kailey's Knowledge Base is still enabled and says so.
3. Copy this extension to `ext/phpbbmodders/knowledgebase`.
4. **Enable** it. Its knowledge base is empty at first, and nothing has been
   imported or copied yet.
5. Go to **Extensions → Knowledge Base → Import**. The page is there because the
   board has data from Kailey's Knowledge Base, and says how many categories and
   articles it found. Choose **Import now** and keep the page open: it works for
   a few seconds at a time and reloads itself until everything is imported.
   - You can leave at any time. The page then says **Continue the import**, and
     carries on where it stopped. Nothing is imported twice.
   - Until the import is finished, categories cannot be added, changed, moved
     or deleted, because the imported ones are placed by their position.
   - If Kailey's Knowledge Base has been enabled again, the import waits until it
     is disabled.
   - Members cannot see the new knowledge base until the import finishes and
     Kailey's reading permission has been carried over, unless you have given
     them *Can view Knowledge Base* yourself. Then they see articles arrive.

   If you do not want the data, choose **Dismiss**. That takes the page off the
   menu for good and deletes nothing. **Stop for good** does the same for an
   import that is part way: what was imported stays, the rest does not come.
6. Go to **Extensions → Knowledge Base → Search** and create the search index,
   so the imported articles can be found by the Knowledge Base search. If there
   is an index already, delete it and create it again.
7. Check your categories, articles and permissions under
   **Extensions → Knowledge Base**.
8. Once you are happy with the result, go to **Customise → Manage extensions**
   and use **Delete data** on `Knowledge Base` (Kailey's). That removes
   its tables, permissions, ACP modules, settings and notifications,
   with its own tools. Then delete the `ext/kinerity/knowledgebase`
   folder. (Kailey's Knowledge Base needs its folder for Delete data, so keep it until then.)
   Don't enable Kailey's Knowledge Base again while this extension is enabled: both use the
   `/kb` pages.
9. Choose **Hide this page** on the Import page to take it off the menu.

## What is imported

- **Categories**, with their order and nesting. A category's description
  becomes plain text, because this extension's category details have no
  BBCode, and is shortened to 255 characters if it is longer.
- **Articles**, with their title, text (BBCode, smilies and links as they
  were), author, dates and view count. Descriptions longer than 255 characters
  are shortened, ending in "…".
  - Approved articles are published.
  - Articles waiting for approval go to the approval queue.
  - Articles Kailey's Knowledge Base marked as deleted or denied are kept, deactivated, so a
    moderator can reactivate or delete them.
  - An article that was in several categories goes in the one Kailey's Knowledge Base created
    first (the lowest category id) and is cross-listed in the others.
  - Articles Kailey's Knowledge Base filed in no category, or only in a category that no
    longer exists, go in a new top-level category called
    "Imported articles without a category".
- **Permissions.** The permissions of Kailey's Knowledge Base applied to the whole knowledge base;
  this extension's apply per category. Each group's and user's Kailey's Knowledge Base
  setting (Yes or Never, set directly or through a role) is given to them on
  every imported category:

  | Kailey's Knowledge Base permission | This extension's permission |
  | --- | --- |
  | `u_kb_read` | Can view Knowledge Base (`u_kb_view`, board-wide) |
  | `u_kb_post` | Can add articles |
  | `u_kb_noapprove` | Can add / modify articles without prior approval |
  | `u_kb_edit` | Can edit own articles |
  | `u_kb_delete` | Can delete own articles |
  | `m_kb_edit` | Can edit articles |
  | `m_kb_delete` | Can delete articles |
  | `m_kb_approve` | Can approve articles |
  | `m_kb_chgposter` | Can change the primary author of submitted articles |
  | `a_kb_manage` | Can manage Knowledge Base (`a_manage_kb`, board-wide) |

  A group or user that already has a setting for `u_kb_view` or `a_manage_kb`
  keeps it.

- **The introduction text** Kailey's Knowledge Base showed above its index. This extension's
  own introduction (Extensions → Knowledge Base → Configuration) starts out
  with that text and is switched on after an import, so visitors still
  see it. Edit it or switch it off there. If you had already written your own,
  the import leaves it as it is.

## What is left of Kailey's Knowledge Base

Nothing of Kailey's Knowledge Base is removed by this extension: its tables, permissions
(with their settings in roles, groups and users), ACP modules, settings,
notification types and its entry in the extensions list all stay until you
use **Delete data** on it (step 8).

A board imported by an earlier build of this extension, which imported while it
was being enabled, keeps working as it is and gets no Import page. If that
import was cut off part way, enable the extension again to finish it.

## Not imported

- Who last edited an article (the "edited by" name in Kailey's Knowledge Base). The edit date is
  kept.
- A category's article count above 65,535, the most that column holds; the
  articles themselves are all imported.
- The per-article BBCode, smilies and links switches: the stored text
  already shows them the way Kailey's Knowledge Base did.
- Old links. Articles and categories get new ids, so links to the pages of Kailey's Knowledge Base
  (`/kb/viewarticle?a=…` and the like) in posts or search engines don't lead to
  the imported articles. The working tables record each article's old and new
  id (`article_id` and `kb_new_id`).

## The working tables

The `kb_kinerity_*` tables hold a copy of the data of Kailey's Knowledge Base as it was, plus the
id each row was given here. Purging this extension leaves them in place, and
after enabling it again the Import page offers them again. Once you are happy with the result you
can drop them with your database tool, for example:

```sql
DROP TABLE phpbb_kb_kinerity_articles;
DROP TABLE phpbb_kb_kinerity_categories;
DROP TABLE phpbb_kb_kinerity_article_category;
```

(Use your board's table prefix in place of `phpbb_`.)

## If something goes wrong

The Import page reports an error rather than carrying on; open it again to
continue. The tables of Kailey's Knowledge Base are never changed, so its data is still there either way. To start
again, restore the database backup from step 1.
