# Book highlights (local_bookhighlights)

Lets students highlight text and keep notes on "book pages", which are Page activities whose content was
generated as a textbook section (wrapped in `<div class="fhb">`). Teachers get a class heatmap of what
students highlighted.

## Students
- Select any text on a book page and a small toolbar appears: 4 highlight colours plus **Note**.
- Tap a highlight to change its colour, write or edit its note, or delete it.
- **My notes** (in the bar under the section header) opens a side drawer that lists this section's highlights in
  reading order. Tap one to jump to it.
- **All my highlights** lists every highlight and note in the course by page, and you can print it.
- **Print** prints the section with the student's own highlights, followed by a list of their notes
  (or save it as a PDF from the print dialog).
- On phones and tablets the toolbar sits at the bottom of the screen so the system copy/look-up menu
  does not cover it. Students can drag it by its handle to where they like; double-tap the handle to put it back.
- The bar tells students that their teacher can see their highlights and notes.

## Teachers
- **Class highlights** (from the book page bar, or the course's More menu) lists the course's book pages
  with counts of students, highlights and notes.
- Each page opens as a heatmap: the darker the text, the more students highlighted it. A side list
  ranks the most-highlighted passages. Tap a passage to see who highlighted it and their notes.
  You can also filter by group or by a single student.

## Making a book page
The plugin works on Page activities whose content has this shape:

```html
<div class="fhb">
  <header class="fhb-head"> ... <h2 class="fhb-title">Section title</h2> ... </header>
  <div class="fhb-body"> ... the section text ... </div>
</div>
```

The highlight bar goes under `.fhb-head` and only text inside `.fhb-body` can be highlighted.
Pages without `class="fhb"` are left alone. Elements with the class `fhb-video` are skipped when
highlighting.

## How highlights survive edits
Each highlight is stored by the text it covers plus up to 64 characters on each side and a position hint,
measured on the page text with whitespace collapsed. After a page is regenerated, highlights re-attach
unless the highlighted words themselves were rewritten. Those show under "Text changed" in the drawer.

## Capabilities
- `local/bookhighlights:highlight` (student, teacher, editingteacher, manager)
- `local/bookhighlights:viewall` (teacher, editingteacher, manager), RISK_PERSONAL. Respects separate groups.

## Privacy
Highlights and notes are personal data. The privacy provider exports and deletes them. They are also removed when the
page, the course or the user is deleted.

## Requirements
Moodle 5.2+.

## License
GNU GPL v3 or later.
