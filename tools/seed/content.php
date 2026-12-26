<?php
/*
 * The sample content tools/seed.php puts into a development site: a small
 * group blog from a fictional harbour town. Dates are relative to the day the
 * seed runs, so the newest posts are always recent.
 */

return array('users' => array('mara' => array('full_name' => 'Mara Lindqvist',
                                              'email' => 'mara@example.org',
                                              'website' => 'https://example.org/mara',
                                              'bio' => 'Boatbuilder by weekend, baker by necessity. Currently bringing a 1962 clinker dinghy back from the dead.',
                                              'group' => 'Author'),
                              'teo' => array('full_name' => 'Teo Bajrami',
                                             'email' => 'teo@example.org',
                                             'website' => 'https://example.org/teo',
                                             'bio' => 'Photographs the harbour before breakfast and plays accordion in a band that rehearses in a net loft.',
                                             'group' => 'Author'),
                              'june' => array('full_name' => 'June Okafor',
                                              'email' => 'june@example.org',
                                              'website' => 'https://example.org/tidemark',
                                              'bio' => 'Runs The Tidemark, a secondhand bookshop on Quay Street with a cat, a stove and too many atlases.',
                                              'group' => 'Author'),
                              'pieter' => array('full_name' => 'Pieter de Vries',
                                                'email' => 'pieter@example.org',
                                                'website' => '',
                                                'bio' => 'Retired ferry engineer. Reads everything, comments on most of it.',
                                                'group' => 'Member')),

             'categories' => array('harbour' => 'Harbour life',
                                   'boats' => 'Boats',
                                   'kitchen' => 'Kitchen',
                                   'walks' => 'Walks',
                                   'reading' => 'Reading'),

             'pages' => array(array('key' => 'about',
                                    'title' => 'About',
                                    'author' => 'admin',
                                    'order' => 1,
                                    'body' => <<<'MD'
**Port Ellery Notes** is a shared notebook kept by a few people who live in, or can't stay away from, a small harbour town at the end of a long road.

We write about what's in front of us: the boats on the slipway, the bread in the oven, the books that wash up at the shop, the path along the cliffs, and the weather, which in Port Ellery is never just background.

Nobody here is paid to write. Posts appear when someone has something to say, which is roughly twice a week in summer and whenever the wind drops in winter.

If you'd like to say hello, leave a comment on any post. We read all of them.
MD),
                              array('key' => 'authors',
                                    'parent' => 'about',
                                    'title' => 'The people who write here',
                                    'author' => 'admin',
                                    'order' => 1,
                                    'body' => <<<'MD'
### Mara Lindqvist

Mara moved here for a job at the boatyard and stayed after it closed. She is restoring *Wren*, a 1962 clinker dinghy she found upside down in a hedge, and writes about it in more detail than anyone asked for.

### Teo Bajrami

Teo takes most of the photographs on this site, usually before seven in the morning. He also plays accordion with The Ropewalk Three, who are better than their name suggests.

### June Okafor

June runs The Tidemark on Quay Street. She posts the quotes, the links, the reading lists and, every December, the opening hours nobody remembers to check.
MD),
                              array('key' => 'colophon',
                                    'parent' => 'about',
                                    'title' => 'Colophon',
                                    'author' => 'admin',
                                    'order' => 2,
                                    'show_in_list' => false,
                                    'body' => <<<'MD'
This site runs on [Chyrp](https://github.com/chyrp/chyrp), with the Stardust+ theme. Posts are written in Markdown.

The photographs are Teo's unless a caption says otherwise. The sound recordings were made on a small handheld recorder wrapped in a sock, which is the only windshield that has ever worked on the quay.
MD),
                              array('key' => 'wren',
                                    'title' => 'Wren',
                                    'author' => 'mara',
                                    'order' => 2,
                                    'body' => <<<'MD'
*Wren* is a 12-foot clinker-built sailing dinghy, larch on oak, built in 1962 by a yard that no longer exists. She spent at least ten years upside down in a hedge before I paid £40 for her and a broken trailer.

The restoration posts are all tagged [wren]({tag:wren}). The short version:

1. Strip her back and find out what's left.
2. Replace the garboard planks and anything else that crumbles.
3. Re-rivet, re-seal, re-paint.
4. Put her in the water and see if she stays on top of it.

As of this autumn, she does.
MD),
                              array('key' => 'wren-parts',
                                    'parent' => 'wren',
                                    'title' => 'Parts and suppliers',
                                    'author' => 'mara',
                                    'order' => 1,
                                    'body' => <<<'MD'
For anyone restoring something similar, this is what went into *Wren* and where it came from.

| Part | Amount | From |
|------|--------|------|
| Larch planking, 12 mm | 2 boards | The timber yard at Polwith |
| Copper rivets and roves | about 400 | A chandlery that still sells them by weight |
| Oak for the stem repair | 1 offcut | Pieter's garage |
| Linseed oil | 5 litres | The farm shop, oddly |
| Bronze rowlocks | 1 pair | Salvaged from the original |

Prices have changed since, so I've left them out.
MD),
                              array('key' => 'walks',
                                    'title' => 'Walks',
                                    'author' => 'teo',
                                    'order' => 3,
                                    'body' => <<<'MD'
The coastal path runs both ways out of Port Ellery. Going east, it climbs steeply to the old coastguard lookout and then stays high for most of the way to Polwith. Going west, it drops to the beach at Carrow Sands and only becomes interesting after the river crossing.

Some things worth knowing before you set off:

- The river at Carrow can only be waded for about two hours either side of low water. Check the tide tables, not the weather app.
- There is no shop between here and Polwith. There is a tap at the chapel, and it works.
- The cliff edge east of the lookout is undercut in places. Stay on the path, even where the path looks like a suggestion.

My notes from a week on the path are in [this post]({post:coastal-path}).
MD),
                              array('key' => 'house-rules',
                                    'title' => 'House rules for comments',
                                    'author' => 'admin',
                                    'order' => 4,
                                    'show_in_list' => false,
                                    'body' => <<<'MD'
Comments are moderated, mostly so we can see them before anyone else does. Be kind, stay roughly on topic, and don't sell anything. Comments with more than two links go to the spam folder automatically, and we rarely look in there.
MD),
                              array('key' => 'authors-notes',
                                    'title' => 'Notes for authors',
                                    'author' => 'admin',
                                    'order' => 5,
                                    'public' => false,
                                    'body' => <<<'MD'
Only logged-in authors can see this page.

- Tag restoration posts with **wren** so the boat page can link to them.
- Photographs go in at full size; the theme scales them down.
- If you're writing something long, use a `<!--more-->` line to keep the front page short, and `<!--page-->` to split it into pages.
MD)),

             'posts' => array(array('feather' => 'text',
                                    'author' => 'admin',
                                    'days_ago' => 190,
                                    'pinned' => true,
                                    'category' => 'harbour',
                                    'tags' => array('meta'),
                                    'likes' => 9,
                                    'title' => 'Welcome to Port Ellery Notes',
                                    'body' => <<<'MD'
This is a shared notebook for a small town at the end of a long road. A few of us have been meaning to start one for years, mostly so that the things we notice stop disappearing into group chats.

Expect posts about boats, bread, books, walks and weather, roughly in that order. Mara is rebuilding a dinghy, Teo is photographing everything that stands still long enough, and June is finally writing down the reading lists people ask for at the shop.

The [About]({page:about}) page has a little more on who we are. Comments are open; be nice.
MD
                                    ,
                                    'comments' => array(array('author' => 'Ruth Mallory', 'email' => 'ruth@example.net', 'url' => '', 'days_after' => 1,
                                                              'body' => "About time. I've been telling June to write these lists down since the shop opened.",
                                                              'replies' => array(array('user' => 'june', 'days_after' => 1,
                                                                                       'body' => 'You have, Ruth. Repeatedly. Consider this a public apology.'))))),

                              array('feather' => 'photo',
                                    'author' => 'teo',
                                    'days_ago' => 186,
                                    'category' => 'harbour',
                                    'tags' => array('photography', 'fog', 'breakwater'),
                                    'likes' => 6,
                                    'title' => 'Fog over the breakwater',
                                    'image' => array('file' => 'fog-over-the-breakwater', 'scene' => 'fog'),
                                    'caption' => "Six in the morning, and the far end of the breakwater simply wasn't there. The foghorn on the point has been silent since 1998, so the only sound was the gulls arguing about it."),

                              array('feather' => 'text',
                                    'author' => 'mara',
                                    'days_ago' => 182,
                                    'category' => 'boats',
                                    'tags' => array('wren', 'restoration', 'boats'),
                                    'likes' => 11,
                                    'title' => 'Wren, part one: a boat in a hedge',
                                    'body' => <<<'MD'
I found her because a dog wouldn't stop barking at a hedge. Behind the brambles, upside down on two rotten railway sleepers, was a 12-foot clinker dinghy with most of her paint gone and a small birch tree growing through the centreboard case.

The farmer said she'd been there "since before the hedge", which I chose to believe. Forty pounds and a borrowed trailer later, she was in the boatyard's old shed with a tarpaulin over her and me standing next to her wondering what I'd done.

<!--more-->

## What's actually there

Once the brambles were off and the hull was turned over, the survey went like this:

- **Planking:** larch, and mostly sound. The two garboard planks, the ones either side of the keel, are soft along their whole length.
- **Frames:** steamed oak, about a third of them cracked. That's normal for a boat this age and not as bad as it sounds.
- **Transom:** solid, with the builder's plate still screwed to it: *W. Penhale & Son, 1962*.
- **Centreboard case:** see above, re: tree.

> A wooden boat is a set of compromises held together by copper and optimism.
> — the man who sold me the rivets

## The plan

I'm going to do this properly, which means slowly. The garboards come first, because nothing else matters if the bottom of the boat isn't there. Then the frames, then the case, then everything that turns out to be wrong in the process of fixing those.

I'll write it up as I go. Part two will be about steaming larch, and about how many attempts it takes.
MD
                                    ,
                                    'comments' => array(array('user' => 'pieter', 'days_after' => 0,
                                                              'body' => "Penhale built good boats. My uncle had one of their crabbers. If the transom's sound you're in better shape than you think.",
                                                              'replies' => array(array('user' => 'mara', 'days_after' => 1,
                                                                                       'body' => "That's the most encouraging thing anyone has said about her so far. Thank you."),
                                                                                 array('author' => 'Sam Hale', 'email' => 'sam@example.net', 'url' => 'https://example.net/sam', 'days_after' => 2,
                                                                                       'body' => "Did the uncle's crabber survive? I've been trying to find out how many Penhale boats are left."))),
                                                        array('author' => 'Ines Carvalho', 'email' => 'ines@example.net', 'url' => '', 'days_after' => 3,
                                                              'body' => "Please keep the birch tree in the photos for part two. It's the best detail."))),

                              array('feather' => 'quote',
                                    'author' => 'june',
                                    'days_ago' => 178,
                                    'category' => 'reading',
                                    'tags' => array('quotes', 'thoreau'),
                                    'likes' => 4,
                                    'quote' => 'I went to the woods because I wished to live deliberately, to front only the essential facts of life, and see if I could not learn what it had to teach, and not, when I came to die, discover that I had not lived.',
                                    'source' => 'Henry David Thoreau, *Walden* (1854)'),

                              array('feather' => 'link',
                                    'author' => 'june',
                                    'days_ago' => 175,
                                    'category' => 'boats',
                                    'tags' => array('boats', 'history'),
                                    'likes' => 2,
                                    'name' => 'How clinker boats are built',
                                    'source' => 'https://en.wikipedia.org/wiki/Clinker_(boat_building)',
                                    'description' => 'For everyone who has asked Mara what "clinker" means and then backed away slowly during the answer. Overlapping planks, riveted together, a method older than the Vikings who made it famous.'),

                              array('feather' => 'text',
                                    'author' => 'mara',
                                    'days_ago' => 170,
                                    'category' => 'kitchen',
                                    'tags' => array('bread', 'recipes', 'sourdough'),
                                    'likes' => 14,
                                    'title' => 'Rye sourdough, the lazy way',
                                    'body' => <<<'MD'
This is the loaf I make every week, because it forgives everything: a cold kitchen, a forgotten timer, a starter that's been ignored since Tuesday. It is dense, sour and keeps for days, which is the point.[^1]

## You need

| Ingredient | Amount |
|------------|--------|
| Rye starter, active | 150 g |
| Wholemeal rye flour | 400 g |
| Strong white flour | 100 g |
| Water, lukewarm | 420 g |
| Salt | 10 g |
| Caraway seeds (optional) | 1 tsp |

## Method

1. Mix everything in a bowl until it looks like wet concrete. Don't knead it; rye doesn't care.
2. Scrape it into a greased 900 g loaf tin and smooth the top with a wet spoon.
3. Cover and leave it somewhere not cold until it has risen by about a third. In summer that's three hours. In January it's whenever you remember.
4. Bake at 230 °C for 15 minutes, then 200 °C for another 45.
5. Leave it in the tin for ten minutes, then on a rack for a **full day** before cutting. I know. Do it anyway.

A printable version of the schedule is in [its own post]({post:sourdough-schedule}).

[^1]: Teo describes it as "structural". He has eaten half of every loaf.
MD
                                    ,
                                    'comments' => array(array('user' => 'teo', 'days_after' => 0,
                                                              'body' => "I stand by \"structural\". It's a compliment."),
                                                        array('author' => 'Ruth Mallory', 'email' => 'ruth@example.net', 'url' => '', 'days_after' => 4,
                                                              'body' => 'Made this on Sunday. Waited the full day. You were right and I resent it.',
                                                              'replies' => array(array('user' => 'mara', 'days_after' => 4, 'body' => "Everyone resents it. That's how you know it worked."))))),

                              array('feather' => 'chat',
                                    'author' => 'teo',
                                    'days_ago' => 166,
                                    'category' => 'harbour',
                                    'tags' => array('music', 'the ropewalk three'),
                                    'likes' => 7,
                                    'title' => 'Band practice, abridged',
                                    'dialogue' => <<<'TXT'
[19:02] Teo (me): Right. From the top of the reel, and this time we all start together.
[19:02] Annie: I did start. You were tuning.
[19:03] Teo (me): Accordions don't tune, Annie. They have moods.
[19:05] Gus: Can we do the slow one first? My fingers are still cold from the boat.
[19:05] Annie: The slow one is the hard one.
[19:06] Gus: The slow one is the one where nobody notices if I'm late.
[19:41] Teo (me): That was actually good.
[19:41] Annie: Write it down. Nobody will believe you.
TXT
                                    ),

                              array('feather' => 'audio',
                                    'author' => 'teo',
                                    'days_ago' => 161,
                                    'category' => 'harbour',
                                    'tags' => array('sound', 'harbour'),
                                    'likes' => 5,
                                    'title' => 'The harbour bell at low water',
                                    'audio' => 'harbour-bell.mp3',
                                    'description' => "The bell on the harbour wall is meant for fog, but at low water the swell knocks it on its own, slowly, like it's thinking. Fourteen seconds recorded from the steps below the lifeboat house."),

                              array('feather' => 'photo',
                                    'author' => 'teo',
                                    'days_ago' => 157,
                                    'category' => 'harbour',
                                    'tags' => array('photography', 'quay'),
                                    'likes' => 3,
                                    'title' => 'Nets drying on the quay',
                                    'image' => array('file' => 'nets-drying-on-the-quay', 'scene' => 'midday'),
                                    'caption' => 'The last two boats still fishing out of Port Ellery hang their nets on the old capstans to dry. It looks like decoration. It smells like work.'),

                              array('feather' => 'text',
                                    'author' => 'june',
                                    'days_ago' => 152,
                                    'category' => 'reading',
                                    'tags' => array('the tidemark', 'bookselling'),
                                    'likes' => 8,
                                    'title' => 'What sells in a seaside bookshop',
                                    'body' => <<<'MD'
People assume summer visitors buy beach reads. They don't, or not from me. They buy those at the station. What they buy at The Tidemark is stranger, and after six summers I've stopped trying to predict it.

Things that sell every single year:

- **Tide tables.** Even though they're free online. People like holding the tides.
- **Old Ordnance Survey maps** of places they've just been, so they can see where they went wrong.
- **Anything with a lighthouse on the cover**, regardless of what's inside.
- **Poetry**, but only if it's small enough for a coat pocket.

Things that never sell, no matter where I put them:

- Books about cruise ships.
- Anything titled *The Secret Life of* something.

The cat is not for sale either, though I'm asked weekly.
MD
                                    ,
                                    'comments' => array(array('author' => 'Sam Hale', 'email' => 'sam@example.net', 'url' => 'https://example.net/sam', 'days_after' => 1,
                                                              'body' => 'I bought a 1950s map of the Carrow estuary from you last August and I still look at it more than my phone.',
                                                              'replies' => array(array('user' => 'june', 'days_after' => 2, 'body' => "That's the best review the shop has ever had."))),
                                                        array('user' => 'pieter', 'days_after' => 2,
                                                              'body' => "What's the cat's position on cruise ships?"))),

                              array('feather' => 'video',
                                    'author' => 'teo',
                                    'days_ago' => 148,
                                    'category' => 'harbour',
                                    'tags' => array('film club', 'animation'),
                                    'likes' => 4,
                                    'title' => 'Saturday film club: Big Buck Bunny',
                                    'video' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
                                    'caption' => "The film club starts its winter season in the reading room with something short enough for the children and strange enough for the adults. Ten minutes, open-source, made by the Blender Foundation in 2008, and still the best thing we've shown on a bedsheet."),

                              array('feather' => 'text',
                                    'author' => 'mara',
                                    'days_ago' => 143,
                                    'category' => 'boats',
                                    'tags' => array('wren', 'restoration', 'boats'),
                                    'likes' => 10,
                                    'title' => 'Wren, part two: the garboard plank',
                                    'body' => <<<'MD'
The garboard is the plank next to the keel, and on a clinker boat it has the most awkward shape of any of them: it starts nearly flat at the middle of the boat and twists almost upright at the bow. You can't cut that shape from a straight board. You have to persuade it.

![Wren in the shed, turned over for the planking work]({uploads}/seed-wren-turned-over.jpg)

<!--more-->

## Steaming, attempt one

The steam box is a length of drainpipe with a wallpaper steamer feeding one end. It works, in the sense that it produces steam. The first plank went in for an hour, came out hot and pliable, and cracked across the grain when I tried to bend the twist into it. Larch doesn't like being rushed.

## Steaming, attempts two to four

Longer in the box. Thinner plank. Clamping it in stages over two days instead of all at once. Attempt four held.

## What I'd tell myself at the start

1. Make a template from thin plywood first. Cutting the template wrong costs a sheet of plywood; cutting the larch wrong costs a week.
2. Buy twice as much timber as you need.
3. The plank will spring back about a third of the way overnight. Over-bend it.

The starboard garboard is in, fastened and, for now, watertight. The port side is next, and I have exactly enough larch left for one attempt.
MD
                                    ,
                                    'comments' => array(array('author' => 'Ines Carvalho', 'email' => 'ines@example.net', 'url' => '', 'days_after' => 1,
                                                              'body' => "Exactly enough larch for one attempt is the most stressful sentence I've read this year."))),

                              array('feather' => 'quote',
                                    'author' => 'june',
                                    'days_ago' => 139,
                                    'category' => 'reading',
                                    'tags' => array('quotes', 'poetry', 'dickinson'),
                                    'likes' => 12,
                                    'quote' => "“Hope” is the thing with feathers –\nThat perches in the soul –\nAnd sings the tune without the words –\nAnd never stops – at all –",
                                    'source' => 'Emily Dickinson, poem 254'),

                              array('key' => 'sourdough-schedule',
                                    'feather' => 'file',
                                    'author' => 'mara',
                                    'days_ago' => 134,
                                    'category' => 'kitchen',
                                    'tags' => array('bread', 'sourdough', 'printables'),
                                    'likes' => 3,
                                    'title' => 'Sourdough schedule (printable)',
                                    'file' => array('name' => 'sourdough-schedule.csv', 'content' => "Step,When,What\n1,Friday 21:00,Feed the starter\n2,Saturday 09:00,Mix the dough\n3,Saturday 12:00,Check the rise\n4,Saturday 13:00,Bake: 15 min at 230 C then 45 min at 200 C\n5,Sunday 13:00,Cut the loaf\n"),
                                    'caption' => 'The rye sourdough schedule as a spreadsheet, for sticking inside a cupboard door. Opens in anything that reads CSV.'),

                              array('key' => 'coastal-path',
                                    'feather' => 'text',
                                    'author' => 'teo',
                                    'days_ago' => 130,
                                    'category' => 'walks',
                                    'tags' => array('coastal path', 'walking', 'photography'),
                                    'likes' => 9,
                                    'title' => 'A week on the coastal path',
                                    'body' => <<<'MD'
I walked from Port Ellery to Polwith and back along the coast, slowly, with a camera and a tent I didn't end up using. This is the diary, split into days.

## Day one: Port Ellery to the lookout

Four miles, all of it uphill. The path leaves the harbour behind the lifeboat house and climbs through gorse until the town looks like a model of itself. I reached the old coastguard lookout at four in the afternoon and sat in it for an hour, because it was the first shelter from the wind all day.

<!--page-->

## Day two: the high path

The best day. The path stays on the cliff top for eight miles and the sea is on your right the whole way, changing colour every time a cloud crosses it. I saw two people all day, both going the other way, both carrying more water than me.

Camped behind the chapel at Trenoweth. The tap works, as promised.

<!--page-->

## Day three: Polwith and back

Polwith has a pub, a bus shelter and a harbour even smaller than ours. I had lunch, looked at the bus timetable for a long time, and walked back instead.

On the way home the fog came in exactly where it did on the first morning of this blog, and the breakwater disappeared again. It felt like a full stop.
MD
                                    ,
                                    'comments' => array(array('user' => 'june', 'days_after' => 1,
                                                              'body' => 'You looked at the bus timetable "for a long time" because the bus only runs on Thursdays. I know you, Teo.'))),

                              array('feather' => 'photo',
                                    'author' => 'teo',
                                    'days_ago' => 125,
                                    'category' => 'walks',
                                    'tags' => array('photography', 'lighthouse'),
                                    'likes' => 15,
                                    'title' => 'The lighthouse at dusk',
                                    'image' => array('file' => 'the-lighthouse-at-dusk', 'scene' => 'dusk'),
                                    'caption' => "St. Ennis light, from the headland on the walk home. It still turns every night, though nobody has lived in the keeper's cottage since the light was automated in 1987."),

                              array('feather' => 'link',
                                    'author' => 'june',
                                    'days_ago' => 121,
                                    'category' => 'harbour',
                                    'tags' => array('weather', 'radio'),
                                    'likes' => 6,
                                    'name' => 'The Shipping Forecast',
                                    'source' => 'https://www.metoffice.gov.uk/weather/specialist-forecasts/coast-and-sea/shipping-forecast',
                                    'description' => 'Half the town listens to it at a quarter to one in the morning, whether or not they own a boat. The written version is here for those of us who fall asleep before "Fair Isle".'),

                              array('feather' => 'text',
                                    'author' => 'admin',
                                    'days_ago' => 117,
                                    'category' => 'harbour',
                                    'tags' => array('meta', 'photography', 'backups'),
                                    'likes' => 2,
                                    'title' => 'How we back up the photo archive',
                                    'body' => <<<'MD'
Teo's photo archive is now larger than everything else on the site combined, so we finally have a backup plan that isn't "Teo's laptop". It runs every night on the small computer under the shop counter.

The whole thing is one `rsync` command and a schedule:

```sh
#!/bin/sh
# Copy new and changed photos to the backup disk, keeping deleted ones for 30 days.
rsync --archive --delete --backup \
      --backup-dir="/mnt/backup/deleted/$(date +%F)" \
      /srv/photos/ /mnt/backup/photos/

find /mnt/backup/deleted -mindepth 1 -maxdepth 1 -mtime +30 -exec rm -rf {} +
```

Once a month, someone takes the backup disk home and brings the other one back, so there's always a copy that isn't in the shop. If the shop floods, which it did in 2014, we lose a night's work at most.
MD
                                    ,
                                    'comments' => array(array('author' => 'Cheap Watches Online', 'email' => 'deals@example.com', 'url' => 'https://example.com/deals', 'days_after' => 2,
                                                              'status' => 'spam', 'body' => 'Great post!! Check our website for the best deals on watches and backup disks.'))),

                              array('feather' => 'chat',
                                    'author' => 'june',
                                    'days_ago' => 112,
                                    'category' => 'reading',
                                    'tags' => array('the tidemark', 'overheard'),
                                    'likes' => 10,
                                    'title' => 'Overheard at the till',
                                    'dialogue' => <<<'TXT'
Customer: Do you have that book with the blue cover?
June (me): Which one?
Customer: It was about a woman. Or possibly a lighthouse.
June (me): To the Lighthouse?
Customer: No, it was definitely blue.
June (me): I'll have a look in the blue section.
Customer: You have a blue section?
June (me): I do now.
TXT
                                    ),

                              array('feather' => 'text',
                                    'author' => 'june',
                                    'days_ago' => 108,
                                    'category' => 'reading',
                                    'tags' => array('reading lists', 'the tidemark'),
                                    'likes' => 13,
                                    'title' => 'Ten books for a long crossing',
                                    'body' => <<<'MD'
Every summer someone buys a ferry ticket to somewhere far and asks me what to read on the way. This is the list I give them. All of it is out of copyright, so you can also find it free on [Project Gutenberg](https://www.gutenberg.org/) if your bag is already full.

1. *Moby-Dick*, Herman Melville. Obviously. Skip the chapters about whale anatomy on the first reading; go back for them on the second.
2. *The Riddle of the Sands*, Erskine Childers. Two men, one small yacht, the German coast, a conspiracy.
3. *Three Men in a Boat*, Jerome K. Jerome. The Thames, not the sea, but the right mood.
4. *Treasure Island*, Robert Louis Stevenson.
5. *The Voyage Out*, Virginia Woolf.
6. *Typhoon*, Joseph Conrad. Short, terrifying, best read in calm weather.
7. *The Sea-Wolf*, Jack London.
8. *Persuasion*, Jane Austen. There's a navy in it, and Lyme Regis.
9. *Captains Courageous*, Rudyard Kipling.
10. *The Odyssey*, Homer, in whichever translation the shop has that week.

For the crossing back:

- Anything at all, because you'll be asleep.
MD
                                    ,
                                    'comments' => array(array('user' => 'pieter', 'days_after' => 1,
                                                              'body' => 'Typhoon is the only book that has ever made me seasick on dry land. Excellent list.',
                                                              'replies' => array(array('user' => 'june', 'days_after' => 1, 'body' => "That's why it's number six. You need to be well into the trip before you read it."),
                                                                                 array('author' => 'Ruth Mallory', 'email' => 'ruth@example.net', 'url' => '', 'days_after' => 3,
                                                                                       'body' => "Agree about Typhoon. Disagree about skipping the whale chapters. They're the best part."))),
                                                        array('author' => 'Seaside Reads', 'email' => '', 'url' => 'https://example.net/seaside-reads/ten-books', 'days_after' => 5,
                                                              'status' => 'pingback', 'body' => '...June Okafor at Port Ellery Notes has a lovely list of ten books for a long crossing, all of them free to read online...'))),

                              array('feather' => 'photo',
                                    'author' => 'mara',
                                    'days_ago' => 103,
                                    'category' => 'boats',
                                    'tags' => array('wren', 'restoration', 'photography'),
                                    'likes' => 7,
                                    'title' => 'Wren, turned over',
                                    'image' => array('file' => 'wren-turned-over', 'scene' => 'overcast'),
                                    'caption' => 'Turned the right way up for the first time since she came out of the hedge. It took four people and a bribe of cake. She looks smaller this way round, and much more like a boat.'),

                              array('feather' => 'quote',
                                    'author' => 'mara',
                                    'days_ago' => 98,
                                    'category' => 'reading',
                                    'tags' => array('quotes', 'melville'),
                                    'likes' => 5,
                                    'quote' => 'It is not down in any map; true places never are.',
                                    'source' => 'Herman Melville, *Moby-Dick*, chapter 12'),

                              array('feather' => 'audio',
                                    'author' => 'teo',
                                    'days_ago' => 94,
                                    'category' => 'harbour',
                                    'tags' => array('sound', 'tide'),
                                    'likes' => 4,
                                    'title' => 'Low tide from the slipway',
                                    'audio' => 'low-tide.ogg',
                                    'description' => 'Twenty seconds of the water going out over the shingle at the bottom of the slipway. Recorded on a still evening, which in Port Ellery means you can hear yourself think, and also the gulls.'),

                              array('feather' => 'text',
                                    'author' => 'mara',
                                    'days_ago' => 88,
                                    'category' => 'boats',
                                    'tags' => array('wren', 'restoration', 'boats'),
                                    'likes' => 12,
                                    'title' => 'Wren, part three: copper rivets and patience',
                                    'body' => <<<'MD'
A clinker boat is held together by hundreds of copper rivets, each one passing through two overlapping planks, capped on the inside with a small copper washer called a rove, and peened over by hand until it's tight. It is the most satisfying and the most tedious job in boatbuilding, and *Wren* needed nearly all of hers replaced.

<!--more-->

## The count

| Where | Rivets | Time |
|-------|-------:|-----:|
| Garboards | 96 | 2 evenings |
| Second and third strakes | 140 | 4 evenings |
| Frames | 118 | 3 evenings |
| Stem and transom | 32 | 1 very long Sunday |
| **Total** | **386** | **a month, give or take** |

## How it's done

It takes two people: one outside with a heavy dolly held against the rivet head, one inside with the rove punch and a small hammer. You call out to each other through the planking. Pieter held the dolly for most of them and claims he can now hear through larch.

> Tap, tap, tap. "Next." Tap, tap, tap. "Next."
> — the entire month of August

Every rivet I did myself at the start is slightly worse than every rivet I did at the end. I can tell which is which. Nobody else can, and I've decided that's good enough.
MD
                                    ,
                                    'comments' => array(array('user' => 'pieter', 'days_after' => 0,
                                                              'body' => "For the record, I can hear through larch. It's a skill now. I'm putting it on my CV.",
                                                              'replies' => array(array('user' => 'mara', 'days_after' => 0, 'body' => "You've earned it. And the cake."))),
                                                        array('author' => 'Sam Hale', 'email' => 'sam@example.net', 'url' => 'https://example.net/sam', 'days_after' => 2,
                                                              'body' => '386 is a very specific number. Did you count, or did you count the roves left in the bag?',
                                                              'replies' => array(array('user' => 'mara', 'days_after' => 3, 'body' => "Both, and they didn't match. 386 is the average."))),
                                                        array('author' => 'Ines Carvalho', 'email' => 'ines@example.net', 'url' => '', 'days_after' => 4,
                                                              'body' => 'The table is the most beautiful thing on this blog and I include the lighthouse.'))),

                              array('feather' => 'video',
                                    'author' => 'teo',
                                    'days_ago' => 82,
                                    'category' => 'harbour',
                                    'tags' => array('film club', 'animation'),
                                    'likes' => 3,
                                    'title' => 'Saturday film club: Sintel',
                                    'video' => 'https://www.youtube.com/watch?v=eRsGyueVLvQ',
                                    'caption' => "This week's short is Sintel, another Blender Foundation film: a girl, a baby dragon and a very long search. Fifteen minutes. Bring tissues; the bedsheet won't help."),

                              array('feather' => 'file',
                                    'author' => 'teo',
                                    'days_ago' => 75,
                                    'category' => 'walks',
                                    'tags' => array('coastal path', 'walking', 'printables'),
                                    'likes' => 6,
                                    'title' => 'Coastal path packing list',
                                    'file' => array('name' => 'coastal-path-packing-list.txt', 'content' => "COASTAL PATH PACKING LIST\n\nEssentials\n- Tide tables for the week (paper)\n- 2 litres of water; refill at the Trenoweth chapel tap\n- Waterproof jacket, even if the forecast says no\n- Map: OS Explorer sheet for Port Ellery and Polwith\n- Head torch\n\nFood\n- Rye bread (Mara's; keeps for days)\n- Cheese, apples, chocolate\n\nNice to have\n- Camera and a spare battery\n- Sit mat for the lookout\n- Bus timetable for Polwith (Thursdays only)\n"),
                                    'caption' => "The list I wish I'd had before the week on the coastal path. Plain text, so it prints on anything."),

                              array('feather' => 'text',
                                    'author' => 'june',
                                    'days_ago' => 66,
                                    'category' => 'harbour',
                                    'tags' => array('the tidemark', 'events', 'reading circle'),
                                    'likes' => 8,
                                    'title' => 'The winter reading circle is back',
                                    'body' => <<<'MD'
Starting next month, the reading circle meets again in the back room of The Tidemark on the first Wednesday of every month, at seven. There's tea, there's the stove, and there's a rule that nobody has to have finished the book.

This winter's books, all chosen by last year's circle:

- **November:** *Persuasion*, Jane Austen
- **December:** *A Christmas Carol*, Charles Dickens, read aloud, with mince pies
- **January:** *The Riddle of the Sands*, Erskine Childers
- **February:** *Typhoon*, Joseph Conrad, because Pieter insisted

Copies of each are on the shelf by the door at a reading-circle discount, which is to say I'll pretend not to notice if you bring it back afterwards.
MD
                                    ,
                                    'comments' => array(array('author' => 'Ines Carvalho', 'email' => 'ines@example.net', 'url' => '', 'days_after' => 2,
                                                              'body' => "Can people who haven't been before just turn up?",
                                                              'replies' => array(array('user' => 'june', 'days_after' => 2, 'body' => 'Yes, please do. Bring a mug if you have a favourite; ours are mostly chipped.'))))),

                              array('feather' => 'photo',
                                    'author' => 'teo',
                                    'days_ago' => 55,
                                    'category' => 'harbour',
                                    'tags' => array('photography', 'swimming', 'night'),
                                    'likes' => 11,
                                    'title' => 'Night swimmers',
                                    'image' => array('file' => 'night-swimmers', 'scene' => 'night'),
                                    'caption' => 'The Thursday swimmers go in at the harbour steps after dark, all year round, and come out shouting. I stay on the steps with the camera and the towels and consider that a contribution.'),

                              array('feather' => 'link',
                                    'author' => 'mara',
                                    'days_ago' => 44,
                                    'category' => 'reading',
                                    'tags' => array('melville', 'free books'),
                                    'likes' => 4,
                                    'name' => 'Moby-Dick, free at Project Gutenberg',
                                    'source' => 'https://www.gutenberg.org/ebooks/2701',
                                    'description' => "June's reading list sent me back to *Moby-Dick*, and I'm reading it on my phone in the shed between rivets. The whale chapters are, as Ruth promised, the best part."),

                              array('feather' => 'text',
                                    'author' => 'mara',
                                    'days_ago' => 30,
                                    'category' => 'boats',
                                    'tags' => array('wren', 'restoration', 'boats', 'launch'),
                                    'likes' => 18,
                                    'title' => 'Wren floats',
                                    'body' => <<<'MD'
She floats.

We put her in at the top of the tide on Saturday morning, from the slipway below the lifeboat house, with half the town watching and the other half pretending not to. For the first ten minutes she took on a little water through the new garboards, which is normal: the planks need to swell before they seal. By lunchtime she was dry.

![Wren on the water, the lighthouse in the background]({uploads}/seed-the-lighthouse-at-dusk.jpg)

<!--more-->

Pieter rowed her across the harbour and back, very slowly, with the expression of a man defusing a bomb. Then I did. She is light, quick to turn, and a little tender, which is a polite way of saying she'll tip you out if you stand up to wave.

> Sixty-four years old, ten of them in a hedge, and she still knows what she's for.

Thank you to everyone who held a dolly, lent a clamp, carried a plank or brought cake. Part four will be about oars, once I've worked out how to make them.
MD
                                    ,
                                    'comments' => array(array('user' => 'pieter', 'days_after' => 0,
                                                              'body' => "Best morning I've had on the water in years, and I spent twenty years on a ferry.",
                                                              'replies' => array(array('user' => 'mara', 'days_after' => 0, 'body' => "You're on the crew list now. That's not a choice."))),
                                                        array('author' => 'Ruth Mallory', 'email' => 'ruth@example.net', 'url' => '', 'days_after' => 0,
                                                              'body' => "I cried on the slipway and I'm not ashamed. Well done."),
                                                        array('user' => 'teo', 'days_after' => 1,
                                                              'body' => "Photos from the launch are coming. All 214 of them. I'll choose some, probably."),
                                                        array('author' => 'Sam Hale', 'email' => 'sam@example.net', 'url' => 'https://example.net/sam', 'days_after' => 2,
                                                              'body' => "I found the Penhale yard records at the county archive. Wren is hull number 31. I'll send you a copy."),
                                                        array('author' => 'A. Visitor', 'email' => 'visitor@example.net', 'url' => '', 'days_after' => 3,
                                                              'status' => 'denied', 'body' => 'Do you sell her? I would pay good money for a boat like this one.'))),

                              array('feather' => 'text',
                                    'author' => 'teo',
                                    'days_ago' => 18,
                                    'category' => 'harbour',
                                    'tags' => array('photography', 'weather'),
                                    'likes' => 7,
                                    'title' => 'Notes on photographing wet stone',
                                    'body' => <<<'MD'
Port Ellery is built of granite, and granite looks like nothing at all when it's dry and like polished metal when it's wet. Most of my favourite photographs here were taken in the ten minutes after rain.

## Things that help

- **Go out immediately.** The quay dries from the edges inward, and the good reflections go first.
- **Get low.** The reflections are in the puddles and the joints between the stones, and you can't see them from standing height.
- **Find one light.** A lit window, a streetlight, the harbour light. Wet stone throws it everywhere.

## Things that don't

- Waiting for the sky to clear. By then it's just a street.
- Lens cloths. They just move the rain around.

The camera doesn't need to be waterproof. You do.
MD
                                    ),

                              array('feather' => 'quote',
                                    'author' => 'june',
                                    'days_ago' => 9,
                                    'category' => 'reading',
                                    'tags' => array('quotes', 'stevenson', 'travel'),
                                    'likes' => 6,
                                    'quote' => 'There is no foreign land; it is the traveller only that is foreign.',
                                    'source' => 'Robert Louis Stevenson, *The Silverado Squatters* (1883)'),

                              array('feather' => 'text',
                                    'author' => 'june',
                                    'days_ago' => 4,
                                    'category' => 'harbour',
                                    'tags' => array('the tidemark', 'opening hours'),
                                    'likes' => 5,
                                    'title' => 'Christmas opening hours at The Tidemark',
                                    'body' => <<<'MD'
The shop will be open more than usual this month, because the stove is lit and I'd rather be there than anywhere else.

| Day | Hours |
|-----|-------|
| Monday to Saturday | 10:00 to 17:00 |
| Sunday | 11:00 to 15:00 |
| Christmas Eve | 10:00 to 13:00 |
| Christmas Day and Boxing Day | Closed |
| 27 December to New Year's Eve | 11:00 to 16:00 |

The reading circle's December meeting is the *Christmas Carol* reading. There will be mince pies. There will not, despite repeated requests, be a Ghost of Christmas Yet to Come in costume.
MD
                                    ,
                                    'comments' => array(array('user' => 'pieter', 'days_after' => 0,
                                                              'body' => "I've already offered to be the ghost. The offer stands."))),

                              array('feather' => 'text',
                                    'author' => 'mara',
                                    'days_ago' => 2,
                                    'status' => 'draft',
                                    'category' => 'boats',
                                    'tags' => array('wren', 'oars'),
                                    'title' => 'Wren, part four: oars',
                                    'body' => <<<'MD'
Notes so far, not ready yet:

- Spruce or ash? Spruce is lighter, ash survives being dropped on the slipway.
- Pieter has a pair of 1970s oars in the garage. Ask whether they're "spare" or "sentimental".
- Find out how long the old Penhale oars were. Sam's archive copy might say.
MD
                                    ),

                              array('feather' => 'text',
                                    'author' => 'teo',
                                    'days_ago' => 20,
                                    'status' => 'private',
                                    'category' => 'harbour',
                                    'tags' => array('photography'),
                                    'title' => "Kit I'm selling before the new year",
                                    'body' => <<<'MD'
Not for the front page; just so the others can see it first.

- The old tripod with the sticky leg. Free to anyone who promises to fix it.
- A 50 mm lens I haven't used since I bought the 35.
- Two camera bags, one of which still smells of the harbour.
MD
                                    ),

                              array('feather' => 'text',
                                    'author' => 'june',
                                    'days_ago' => 40,
                                    'status' => 'registered_only',
                                    'category' => 'reading',
                                    'tags' => array('the tidemark', 'first editions'),
                                    'likes' => 3,
                                    'title' => "Members' preview: the first-edition shelf",
                                    'body' => <<<'MD'
Registered readers get first look before these go in the window on Saturday:

- A 1902 first edition of *The Riddle of the Sands*, with its folding maps intact.
- *Treasure Island*, an 1883 first edition, rebound but complete.
- A signed copy of a local history of the Penhale yard, which Mara has already asked me to hold.

Ask at the till. I'll hold anything for a week.
MD
                                    ),

                              array('feather' => 'text',
                                    'author' => 'admin',
                                    'scheduled_for' => '1 January next year 11:00',
                                    'status' => 'scheduled',
                                    'category' => 'harbour',
                                    'tags' => array('swimming', 'events'),
                                    'title' => "New Year's Day swim: where to meet",
                                    'body' => <<<'MD'
The New Year's Day swim leaves from the harbour steps at eleven. The Thursday swimmers will be there from half past ten with a flask and strong opinions about technique.

Bring a towel, something warm for afterwards and someone to hold your coat. Teo has promised not to photograph anyone who asks him not to, and to photograph everyone else.
MD
                                    )),

             'attachments' => array(array('entity' => 'post', 'key' => 'sourdough-schedule', 'file' => 'sourdough-timings.txt',
                                          'text' => "Rye sourdough, one loaf\n\nFriday 21:00   feed the starter\nSaturday 09:00 mix the dough\nSaturday 13:00 bake\n"),
                                    array('entity' => 'post', 'key' => 'coastal-path', 'file' => 'coastal-path-from-the-lookout.png',
                                          'scene' => 'midday'),
                                    array('entity' => 'page', 'key' => 'wren-parts', 'file' => 'wren-parts-list.txt',
                                          'text' => "Wren: parts still to buy\n\n2 bronze rowlocks\n1 pair of oars, 7 ft\n4 m of half-round brass\n")));
