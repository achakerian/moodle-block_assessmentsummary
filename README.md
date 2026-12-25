# Assessment summary block

A small, free Moodle block that shows students every assessment in a course, what it is worth
and when it is due. Students can also type in marks they might get, to see where that would leave
them.

The block is filled entirely from the gradebook and the activity settings. It never reads a real
grade, a submission or any progress, and it stores nothing.

**Status:** version 1.0.0-beta. **Licence:** GNU GPL v3 or later (see `LICENSE`).

## What students see

| Assessment | Weight | Due | What if I get… |
|---|---|---|---|
| Quiz 1 | 10% | Fri 20 March, 5:00 pm | `85` % |
| Project report | 40% | Mon 4 May, 11:55 pm | `70` % |
| Final exam | 50% | No date set | |

Under the table: "Course total so far: 36.5 / 50 (73%)" and "Still to come: 50%".

- Each row is one graded item. The name links to the activity when there is one.
- The **weight** is the item's share of the course total, before anyone's grades are taken into
  account.
- The **due date** is the viewing student's own date, so a quiz override or an assignment extension
  shows for that student only. Nobody sees another person's extended date.
- Rows are in due date order, with undated items last.
- Dates are short ("Fri 5 Mar") so the table fits the side drawer; hover over a date to see the full date and time.
- The **What-If** column has a box for each row. Type a mark from 0 to 100 and the total updates
  as you type. Anything that is not a number from 0 to 100 shows an error beside that box and is
  left out of the total. Scale items have no box and count as "still to come".

### Screenshots

Taken on Moodle 4.5 with the Boost theme, in a demo course.

A student's course page on a desktop screen, with the block in the right-hand drawer:

![Student view on a desktop screen](screenshots/student-desktop.png)

The same student with some marks typed in. Only the best two quizzes count, so the total is
(8 + 9) out of 20 plus 78% of the 30% essay, which is 40.4 out of 50:

![Student view with a What-If total](screenshots/student-whatif.png)

At phone width:

![Student view at phone width](screenshots/student-phone.png)

A teacher who has left the lab report out of the block sees a warning that the weights no longer add up to 100%:

![Teacher view with a warning](screenshots/teacher-warning.png)

The block settings:

![The block settings form](screenshots/settings-form.png)

## Install

You need Moodle 4.5, 5.2 or 5.3, on PostgreSQL or MySQL (see *Supported versions* for what was tested).

**From a ZIP file.** The ZIP must hold a single folder named `assessmentsummary`. Build it from the
repository root with:

```
git archive --format=zip --prefix=assessmentsummary/ HEAD -o assessmentsummary.zip
```

GitHub's "Download ZIP" will not install as it is: its folder has the repository's name, not
`assessmentsummary`. Upload the built ZIP in *Site administration › Plugins › Install plugins*.

**By hand.** Put the plugin folder at:

- `blocks/assessmentsummary` on Moodle 4.5
- `public/blocks/assessmentsummary` on Moodle 5.1 and later (these versions serve from a `public/`
  directory)

Then visit *Site administration › Notifications* to finish the install.

## Add it to a course

1. Open the course and turn on **Edit mode**.
2. Open the block drawer, then choose **Add a block**.
3. Choose **Assessment summary**.

The block can be added to course pages only, and once per course. It sits in the course page's block
area. In the Boost theme that is the right-hand block drawer, which is closed by default, so tell
your students to open it.

## Settings

Open the block's menu and choose **Configure Assessment summary block**.

| Setting | What it does |
|---|---|
| Block title | The heading. The default is "Assessments". |
| Show weights | On by default. Off hides the Weight column and the What-If. |
| Show What-If calculator | On by default. |
| Items to leave out | Graded items that should not appear. They are left out for everyone. |

The block also follows the course setting **Show activity dates**. When that is off, the Due column
is hidden, no dates are read, and the rows are in gradebook order.

The list of items to leave out is carried through course backup and restore, import and rollover to
a new term. Items that are not in the restored course are dropped from it. When you import into a
course that already has the block, the target course keeps its own block and settings.

## How the numbers are worked out

The block shows nothing rather than something that might be wrong. A blank weight is the block
saying "I can't be sure".

**Which rows appear.** A row is a graded activity item or a manual item. Category totals, the course
total, outcomes and items with no grade or a text grade are never rows. Students do not see an item
that is hidden in the gradebook (including "hidden until" a future date), an item in a hidden
category, or an activity they cannot see on the course page. A hidden item's name, weight and date
appear nowhere in what the student receives, including the data the What-If uses. Activities that
are shown greyed out because of a restriction stay in the list, without a link. Teachers see
everything, with anything hidden from students (a hidden grade item or category, or an activity
students cannot see on the course page) marked "Hidden from students".

**Supported grading methods.** Weights are worked out for **Natural** and **Weighted mean of
grades**. Every category from the item up to the course must use one of these. If any does not, the
item's weight is blank. The block never guesses.

- In Natural grading, an item's share is its share of its category. In Weighted mean it is the
  item's weight divided by the total of its siblings' weights. For an item inside categories, the
  shares are multiplied together up to the course.
- **Extra credit** items show "Extra credit" instead of a percentage.
- **Calculated totals.** If a course or category total is a formula (a calculated total), the
  items under it show a blank weight.
- **Drop lowest.** Where Moodle really applies it, the items in the category show no weight of their
  own. A label row shows the category's weight once with "Lowest N dropped", and the items sit
  beneath it. In Natural grading, dropping the lowest makes the category's maximum smaller: three
  items out of 10 with the lowest one dropped count as out of 20, and the weights reflect that. If
  "drop lowest" is set but Moodle does not apply it (for example, the items have different maximum
  grades), the block treats the category as having no drop rule, as Moodle does.
- **Keep highest** is not supported, so those categories show blank weights. Moodle's default site
  settings also switch "keep highest" off, so you will only meet it if it was turned on.
- **Right after a gradebook edit,** weights can be blank for a short while, until Moodle
  recalculates. Opening *Gradebook setup* does this. A teacher sees a note saying so.

**Why weights can differ from other pages.** The user report shows weights for each student, and
rescales them for "Exclude empty grades" and for hidden items. Gradebook setup shows raw
coefficients, or an item's share of its own category only. The block shows the item's share of the
whole course, the same for everyone. When items are hidden from a student the weights they see can
add up to less than 100%. That is expected.

**How a teacher checks a weight.** Open *Gradebook setup* and multiply the item's share of its
category by the category's share of its parent, and so on up to the course. For example, a quiz
worth 25% of a category that is worth 40% of the course is worth 10% of the course (0.25 × 0.40).

**Teacher warnings.** Teachers who can manage the gradebook see a note when the weights shown do
not add up to 100% (extra credit is not counted), or when some weights cannot be shown because of an
unsupported grading method or a calculated total.

## The What-If calculator

The total is **marks earned out of the weight of the assessments you have typed marks for**. Each
mark counts for its item's weight, so an 85% mark on a 10% quiz earns 8.5 out of 10, and the
percentage is shown against only the items you have filled in. For example, "36.5 / 50 (73%)" means
36.5 earned out of 50 attempted. "Still to come" is the weight of the items you have not filled in.
Extra credit adds to the total without adding to the amount attempted. If you have typed marks for
extra credit items only, the block keeps asking for a mark instead of showing a total. In a
drop-lowest category, the lowest marks you have typed are dropped only once enough marks are typed
for Moodle to apply the rule.

Once every mark is typed, the total matches the gradebook for the supported courses described
above. While it is only partly filled in, the estimate can differ from the gradebook's own running
total in courses with weighted categories, because Moodle works out a running total in its own way
there. It is an estimate only, and says so on the block.

The calculator is **not shown**:

- when the setting is off, or weights are off;
- when no row has a box to type in (for example, every item is graded on a scale);
- when any weight is blank (nothing is shown in its place for students; a teacher sees a line
  saying why);
- to students when a drop-lowest category contains items they cannot see, because Moodle counts
  those items and the student cannot (the teacher sees a note).

## Privacy

The block stores no personal data and makes no copy of anything. There are no database tables, web
services, scheduled tasks or outside services. Everything a student types into the What-If stays in
their browser: nothing is stored or sent, and a reload clears it. The block implements Moodle's
privacy API as a "null provider".

## Supported versions

`version.php` allows Moodle 4.5 to 5.3, but 4.5, 5.2 and 5.3 are the tested versions.

| Moodle | PHP |
|---|---|
| 4.5 | 8.1 or later (tested on 8.3) |
| 5.2 | 8.3 or later |
| 5.3 | 8.3 or later |

The full PHPUnit and Behat suites pass on Moodle 4.5 with PostgreSQL 16 and with MySQL 8.4 (the
`mysqli` driver). The GitHub workflow in `.github/workflows/ci.yml` runs `moodle-plugin-ci` on
PostgreSQL and MariaDB for each Moodle version (Moodle 5.3 itself needs PostgreSQL 17 or MariaDB
11.4). The plugin has no tables and uses only Moodle's database API.

## Development

The `dev/` folder holds a Docker setup that runs a Moodle with the plugin mounted in. It is not
part of the plugin ZIP.

```
cp dev/.env.example dev/.env     # then fill in the three passwords (see the comments in the file)
./dev/install.sh                 # build, start, install and seed Moodle 4.5 on http://127.0.0.1:8082
./dev/check.sh                   # phplint, phpcs, grunt, and a check that amd/build is current
./dev/phpunit.sh
./dev/behat.sh
```

To try another version, set `MOODLE_BRANCH` (for example `MOODLE_503_STABLE`) and give it its own
`MOODLE_SITE` name and `MOODLE_PORT`, so the volumes do not clash. Moodle 5.3 also needs
`MOODLE_DB_VERSION=17` (PostgreSQL) or `11.4` (MariaDB). The scripts switch to the
`public/` layout for 5.1 and later by themselves.

Do not point the dev setup at a real site: it enables developer debugging and uses throwaway
passwords from `dev/.env`.

## Support

Issues and questions: https://github.com/achakerian/moodle-block_assessmentsummary/issues. Please report security problems privately through the Security tab rather than as a public issue.

## Licence

Copyright 2026 Aaron Chakerian. Released under the GNU General Public License, version 3 or later.
