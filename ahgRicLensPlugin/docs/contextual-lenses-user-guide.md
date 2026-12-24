---
title: Contextual lenses
category: Search and discovery
---

# Contextual lenses

A search finds records by their words. A lens finds what is connected. Start from a body, a person, a place or a fonds, choose which relations to follow, which way and how far, and the lens keeps what that finds as one result you can open as a graph or as a table. "Who did this council answer to, what did it control, and which records did it create?" is a lens. So is "everything inside this fonds, as it is arranged".

A lens changes nothing in the catalogue. It never adds a relation, edits a description or creates a record set.

Lenses follow the Contextual Lens of the OpenRiC CDKR framework (https://openric.org/cdkr/), and a lens definition can be exchanged with RelaRiC.

## Where to find it

**Manage, Contextual lenses** (for contributors, editors and administrators), or go to `/ricLens`. Anyone with an account can make a lens. Visitors who are not signed in see only lenses offered to the public.

## Making one

Choose a purpose. Three of them fill in the form for you:

- **An institution's governance.** Who a body answered to and controlled, what it succeeded, and the records it created or accumulated. Start from a corporate body. Two steps out.
- **The relations of a person or family.** Family, friends, associates and colleagues, and the records they created, accumulated or are the subject of. One step out.
- **An arrangement.** What a fonds, series or file holds, down to three levels, as it is arranged.

**Research question** starts empty. To start from a particular record, open `/ricLens/new?seed=` followed by its slug.

Then work down the form:

1. **Where it starts.** One starting point per line: the address of a description, authority record, repository or place on this catalogue, or simply its slug. **Find a starting point by name** searches for you and adds the address. You can only start from something you may read.
2. **Which relations it follows.** Each relation reads from its subject to its object: the file *was created by* the council. Follow relations as they read, the other way, or either way, and say how many steps to take from the start, up to three.
3. **Which relations count.** Everything on this catalogue is *documented* (a person described it, or an import brought it) and *accepted*. AtoM keeps no relations that only a model asserted, or that are disputed, so a lens that counts only those follows nothing.
4. **What it selects.** Tick nothing to keep everything it reaches. Tick **People** and only people are selected; whatever lies on the way to them is kept as *context*, and marked so.
5. **Limits**, if you want lower ones than the catalogue's: at most 1,000 entities, 5,000 relations and 30 seconds. A visitor who is not signed in always gets at most 300, 1,000 and 10.

You can instead paste a lens definition (JSON, schema version 1), for example one downloaded from RelaRiC. Anything in it this catalogue does not know, such as a field, a relation or a condition on time and place, is refused with a message saying what, rather than ignored.

**Save and run** saves the lens and shows its result.

## Which relations a lens can follow

Each relation is a RiC-O 1.1 property, read from AtoM's own data:

| Relation | Comes from |
| --- | --- |
| is or was included in | the arrangement (a description's parent) |
| is or was held by | the repository of a description |
| was created by, was accumulated by | creation and accumulation events |
| results or resulted in, is or was performed by | every event, as an activity |
| has or had the subject | name, subject and place access points of a description |
| has the documentary form type | genre access points |
| is associated with the record resource | related material descriptions |
| has or had the subordinate, is or was the controller of, has the successor | hierarchical and temporal relations between authority records |
| has the child, has the descendant, has the sibling, has or had the spouse, has a family association with | family relations |
| knows, is associated with the agent, has or had a work relation with | associative relations |
| any of the above | typed RiC relations made with RiC cataloguing |

: Relations a lens can follow

AtoM data with no RiC-O property is left out of every lens rather than guessed: the bare "hierarchical" and "temporal" categories, "is the owner of", function relations, donors, rights, accessions and physical storage.

## Who sees what

Every run uses the reader's own rights, the same checks the record pages use: publication status, security classification, embargoes, donor restrictions, ICIP and ODRL restrictions, and AtoM's own permissions. A draft, embargoed, classified or otherwise restricted description is never followed, counted or named, and neither is anything that can only be reached through it. A limit is never used up by something you may not see.

Sharing a lens shares its title and its rules, never a record. Two people can run the same lens and rightly get different results, and no page says that something was left out. Starting points you may not read are left off the lens's page.

A new lens is seen only by you. On its page you can share it with everyone who has an account, or, if you may publish descriptions, with the public. Once it is shared, anyone who may publish descriptions can revise it, share it differently or delete it, so it does not depend on one person's account. The definition, which names its starting points, downloads only for those who may revise it.

## Reading the result

The same result shows as a **graph** and as two **tables**, one of entities and one of relations. Changing from one to another does not run the lens again.

- **Complete within what you may read** means that nothing you may read was cut off. It does not mean the archive holds nothing more.
- **This result is partial** means a limit was reached, and says which. Take fewer steps, follow fewer relations, or start from something narrower.
- In the graph, starting points are in the middle and each further step is a ring further out. Squares are units of description, circles agents, diamonds places, hexagons activities. Filled shapes are selected; pale shapes with a dashed edge are context. Each shape is a link to its page. The graph draws the 150 entities nearest the start; the tables list them all.
- The tables work with a keyboard and a screen reader. The relations table says what each relation rests on: the AtoM relation, event or access point it was read from.

## Running it again

Each run is kept under **Runs you may open**. Your runs are yours; nobody else can open them. A visitor's run of a public lens belongs to the public, is shown again for five minutes rather than run again, and only the last 20 are kept.

A kept result holds identifiers, not titles. Each time it is opened, everything in it is checked again against your rights and against the catalogue as it is now. If anything in it was withdrawn, embargoed, unpublished or changed since, the page says the catalogue has changed and shows none of it. Run the lens again.

**About this result** gives its identifier and a SHA-256 checksum, and the manifest can be downloaded. That shows the kept result is intact. It is not a copy of the catalogue as it stood, and the lens cannot be replayed against the catalogue as it was.

## Revising

Saving a change makes a new revision; earlier revisions are kept and can be downloaded from the lens's page, and earlier runs still name the revision they ran. If someone else revised the lens while you had it open, your change is refused and you are asked to open it again, so nobody's work is lost.

Deleting a lens deletes its revisions, runs and results, and nothing else.

## For administrators

The plugin is `ahgRicLensPlugin`. It adds four tables of its own (`ric_lens`, `ric_lens_revision`, `ric_lens_execution`, `ric_lens_result`) from `database/install.sql`, and writes to no other table. It needs framework 2.19 or later (`RecordAccess`, `SearchAccessFilterService`, `CsrfService`). The check `php ahgRicLensPlugin/testing/lens-check.php` runs without a database or Symfony.
