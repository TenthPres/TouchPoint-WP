<?php
/**
 * Tests for what Involvements and Meetings share: their parents, their children, and how they're titled in lists
 *
 * @package TouchPointWP\Tests\WordPress
 */

namespace tp\TouchPointWP\Tests\WordPress;

use tp\TouchPointWP\Involvement;
use tp\TouchPointWP\Involvement_PostTypeSettings;
use tp\TouchPointWP\InvolvementOrMeeting;
use tp\TouchPointWP\Meeting;
use tp\TouchPointWP\Taxonomies;
use tp\TouchPointWP\TouchPointWP;
use WP_Post;

/**
 * Test case for InvolvementOrMeeting, which Involvement and Meeting extend.  Everything it does works from the post, so
 * these tests make the posts that an import would, and ask the objects about them.
 *
 * Meetings and involvements are posts of the same type, as they are on a site.  The current time is Tuesday,
 * 2026-03-10 at noon, except where a test lists children, which compares with the real time.
 *
 * @covers tp\TouchPointWP\InvolvementOrMeeting
 */
class InvolvementOrMeeting_Test extends WPTestCase
{
    private const POST_TYPE = 'tp_inv_family';

    private int $nextInvolvementId = 100;
    private int $nextMeetingId = 500;

    public function set_up(): void
    {
        parent::set_up();

        register_post_type(self::POST_TYPE, ['public' => true, 'hierarchical' => true]);
        register_post_status(Involvement::POST_STATUS_HIDDEN, [
            'public'              => false,
            'internal'            => true,
            'exclude_from_search' => true,
        ]);

        // As on a site, where a post's Divisions are read from the taxonomy.
        register_taxonomy(Taxonomies::TAX_DIV, self::POST_TYPE);

        $this->useTypeSettings(['hierarchical' => true]);

        // The meeting's name for itself, which exists while the Meeting Calendar does.
        $this->setSetting('enable_meeting_cal', 'on');
        $this->rebuildSettingsFields();

        $this->setNow('2026-03-10 12:00');
    }

    /**
     * Set how the involvement type of the test posts is set up.
     *
     * @param array $settings Properties of Involvement_PostTypeSettings.
     */
    private function useTypeSettings(array $settings): void
    {
        self::setStatic(
            Involvement_PostTypeSettings::class,
            'settings',
            [new Involvement_PostTypeSettings((object)(['postType' => 'inv_family'] + $settings))]
        );
    }

    /**
     * Make the post of an involvement.
     *
     * @param string $title
     * @param int    $parentId
     * @param string $status
     *
     * @return int The post's ID.
     */
    private function makeInvolvementPost(string $title, int $parentId = 0, string $status = 'publish'): int
    {
        $id = self::factory()->post->create([
            'post_type'   => self::POST_TYPE,
            'post_title'  => $title,
            'post_parent' => $parentId,
            'post_status' => $status,
        ]);
        update_post_meta($id, TouchPointWP::INVOLVEMENT_META_KEY, $this->nextInvolvementId++);

        return $id;
    }

    /**
     * Make the post of a meeting.
     *
     * @param string  $title
     * @param int     $parentId
     * @param ?int    $start    When it starts, as a timestamp.  Null for none.
     * @param ?int    $end      When it ends, as a timestamp.  Null for none.
     * @param int     $status   1 for scheduled, 0 for cancelled.
     * @param ?int    $mtgId    The meeting ID.  Negative for a group of meetings.
     *
     * @return int The post's ID.
     */
    private function makeMeetingPost(
        string $title,
        int $parentId = 0,
        ?int $start = null,
        ?int $end = null,
        int $status = 1,
        ?int $mtgId = null
    ): int {
        $id = self::factory()->post->create([
            'post_type'   => self::POST_TYPE,
            'post_title'  => $title,
            'post_parent' => $parentId,
        ]);
        update_post_meta($id, Meeting::MEETING_META_KEY, $mtgId ?? $this->nextMeetingId++);
        update_post_meta($id, Meeting::MEETING_STATUS_META_KEY, $status);
        if ($start !== null) {
            update_post_meta($id, Meeting::MEETING_START_META_KEY, $start);
        }
        if ($end !== null) {
            update_post_meta($id, Meeting::MEETING_END_META_KEY, $end);
        }

        return $id;
    }

    private function involvementFor(int $postId): Involvement
    {
        return Involvement::fromPost(get_post($postId));
    }

    private function meetingFor(int $postId): Meeting
    {
        return Meeting::fromPost(get_post($postId));
    }

    /**
     * The post IDs of a list of items, in order.
     *
     * @param InvolvementOrMeeting[] $items
     *
     * @return int[]
     */
    private static function postIds(array $items): array
    {
        return array_map(fn($i) => $i->post_id(), $items);
    }

    //////////////////////////
    // titleWithinParent    //
    //////////////////////////

    /**
     * @return array[] [the child's title, the parent's title, the title within the parent]
     */
    public static function provider_titlesWithinTheirParents(): array
    {
        return [
            'a colon'                  => ['Global Outreach Conference: Luncheon', 'Global Outreach Conference', 'Luncheon'],
            'a dash'                   => ['Winter Retreat - Friday Dinner', 'Winter Retreat', 'Friday Dinner'],
            'nothing in common'        => ['Friday Dinner', 'Winter Retreat', 'Friday Dinner'],
            'only the parent\'s title' => ['Winter Retreat', 'Winter Retreat', 'Winter Retreat'],
            'a different start'        => ['Spring Retreat: Friday Dinner', 'Winter Retreat', 'Spring Retreat: Friday Dinner'],
        ];
    }

    /**
     * @dataProvider provider_titlesWithinTheirParents
     */
    public function test_titleWithinParent_leavesOutTheParentsTitle(string $title, string $parentTitle, string $expected): void
    {
        $parent = $this->makeInvolvementPost($parentTitle);
        $child  = $this->makeInvolvementPost($title, $parent);

        $this->assertSame($expected, $this->involvementFor($child)->titleWithinParent());
    }

    public function test_titleWithinParent_doesNotChangeTheStoredTitle(): void
    {
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Winter Retreat: Friday Dinner', $parent);

        $this->involvementFor($child)->titleWithinParent();

        $this->assertSame('Winter Retreat: Friday Dinner', get_post($child)->post_title);
    }

    public function test_titleWithinParent_withoutAParentIsTheFullTitle(): void
    {
        $post = $this->makeInvolvementPost('Winter Retreat: Friday Dinner');

        $this->assertSame('Winter Retreat: Friday Dinner', $this->involvementFor($post)->titleWithinParent());
    }

    public function test_titleWithinParent_canBeGivenAParentToDisplayWithin(): void
    {
        $other = $this->makeInvolvementPost('Winter Retreat');
        $post  = $this->makeInvolvementPost('Winter Retreat: Friday Dinner');   // Not under it, though.

        $this->assertSame('Friday Dinner', $this->involvementFor($post)->titleWithinParent(get_post($other)));
    }

    public function test_titleWithinParent_aParentOfAnotherTypeIsNotUsed(): void
    {
        $parent = self::factory()->post->create(['post_type' => 'page', 'post_title' => 'Winter Retreat']);
        $post   = $this->makeInvolvementPost('Winter Retreat: Friday Dinner');

        $this->assertSame(
            'Winter Retreat: Friday Dinner',
            $this->involvementFor($post)->titleWithinParent(get_post($parent))
        );
    }

    public function test_titleWithinParent_meetingsAreTitledTheSameWay(): void
    {
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeMeetingPost('Winter Retreat: Friday Dinner', $parent, time() + 3600);

        $this->assertSame('Friday Dinner', $this->meetingFor($child)->titleWithinParent());
    }

    public function test_titleWithinParent_aFilterCanChangeIt(): void
    {
        $received = null;
        add_filter('tp_title_within_parent', function (...$args) use (&$received) {
            $received = $args;

            return 'Changed';
        }, 10, 4);
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Winter Retreat: Friday Dinner', $parent);

        $this->assertSame('Changed', $this->involvementFor($child)->titleWithinParent());

        $this->assertSame('Friday Dinner', $received[0], 'The title it would have used.');
        $this->assertSame($child, $received[1]->ID, 'The post.');
        $this->assertSame($parent, $received[2]->ID, 'The parent.');
        $this->assertSame('Winter Retreat: Friday Dinner', $received[3], 'The full title.');
    }

    public function test_titleWithinParent_aFilterCanTurnItOffByReturningTheFullTitle(): void
    {
        add_filter('tp_title_within_parent', fn($title, $post, $parent, $fullTitle) => $fullTitle, 10, 4);
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Winter Retreat: Friday Dinner', $parent);

        $this->assertSame('Winter Retreat: Friday Dinner', $this->involvementFor($child)->titleWithinParent());
    }

    ///////////////////
    // titleInList   //
    ///////////////////

    public function test_titleInList_isTheTitleWithinTheParentOnTheParentsPage(): void
    {
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Winter Retreat: Friday Dinner', $parent);

        $this->go_to(get_permalink($parent));

        $this->assertSame('Friday Dinner', $this->involvementFor($child)->titleInList());
    }

    public function test_titleInList_isTheFullTitleOnAnyOtherPage(): void
    {
        $parent  = $this->makeInvolvementPost('Winter Retreat');
        $sibling = $this->makeInvolvementPost('Spring Retreat');
        $child   = $this->makeInvolvementPost('Winter Retreat: Friday Dinner', $parent);

        $this->go_to(get_permalink($sibling));
        $this->assertSame('Winter Retreat: Friday Dinner', $this->involvementFor($child)->titleInList(), 'On another post\'s page.');

        $this->go_to(home_url('/'));
        $this->assertSame('Winter Retreat: Friday Dinner', $this->involvementFor($child)->titleInList(), 'On the home page.');

        $this->go_to(get_post_type_archive_link(self::POST_TYPE) ?: home_url('/?post_type=' . self::POST_TYPE));
        $this->assertSame('Winter Retreat: Friday Dinner', $this->involvementFor($child)->titleInList(), 'In an archive.');
    }

    public function test_titleInList_aPostWithoutAParentIsAlwaysTheFullTitle(): void
    {
        $post = $this->makeInvolvementPost('Winter Retreat: Friday Dinner');

        $this->go_to(get_permalink($post));

        $this->assertSame('Winter Retreat: Friday Dinner', $this->involvementFor($post)->titleInList());
    }

    /////////////////////
    // headerImage     //
    /////////////////////

    /**
     * An image in the media library, which WordPress will say has an address without a file behind it.
     *
     * @param string $title
     *
     * @return int
     */
    private function makeImage(string $title = 'Retreat Photo'): int
    {
        add_filter('wp_get_attachment_image_src', fn() => ['http://example.org/photo.jpg', 10, 10, false]);

        return self::factory()->attachment->create(['post_mime_type' => 'image/jpeg', 'post_title' => $title]);
    }

    public function test_headerImage_isNullWithoutAnImage(): void
    {
        $this->assertNull($this->involvementFor($this->makeInvolvementPost('Winter Retreat'))->headerImage());
    }

    public function test_headerImage_isThePostsImageWithItsAddressAndDescription(): void
    {
        $post = $this->makeInvolvementPost('Winter Retreat');
        update_post_meta($post, '_thumbnail_id', $this->makeImage('Retreat Photo'));

        $image = $this->involvementFor($post)->headerImage();

        $this->assertSame('http://example.org/photo.jpg', $image->url);
        $this->assertSame('Retreat Photo', $image->alt);
    }

    public function test_headerImage_isReadyToPutInHtml(): void
    {
        $post  = $this->makeInvolvementPost('Winter Retreat');
        $image = $this->makeImage();
        update_post_meta($post, '_thumbnail_id', $image);
        wp_update_post(['ID' => $image, 'post_title' => 'A "quoted" title']);
        add_filter('wp_get_attachment_image_src', fn() => ['http://example.org/a photo.jpg?a=1&b=2', 10, 10, false]);

        $header = $this->involvementFor($post)->headerImage();

        $this->assertSame(esc_url('http://example.org/a photo.jpg?a=1&b=2'), $header->url);
        $this->assertStringNotContainsString('"', $header->alt);
    }

    public function test_headerImage_isTheImageOfAnAncestorWhenThePostHasNone(): void
    {
        add_filter('post_thumbnail_id', [Involvement::class, 'filterThumbnailId'], 10, 2);   // As the plugin does.
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Friday Dinner', $parent);
        update_post_meta($parent, '_thumbnail_id', $this->makeImage('Retreat Photo'));

        $image = $this->involvementFor($child)->headerImage();

        $this->assertSame('http://example.org/photo.jpg', $image->url);
        $this->assertSame('Retreat Photo', $image->alt);
    }

    public function test_headerImage_aMeetingHasOneToo(): void
    {
        $meeting = $this->makeMeetingPost('Friday Dinner', 0, time() + 3600);
        update_post_meta($meeting, '_thumbnail_id', $this->makeImage('Dinner Photo'));

        $this->assertSame('Dinner Photo', $this->meetingFor($meeting)->headerImage()->alt);
    }

    ////////////////////
    // parentLink     //
    ////////////////////

    public function test_parentLink_linksToAPublishedParent(): void
    {
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Friday Dinner', $parent);

        $this->assertSame(
            '<a href="' . esc_url(get_permalink($parent)) . '">Winter Retreat</a>',
            $this->involvementFor($child)->parentLink()
        );
    }

    public function test_parentLink_isNullWithoutAParent(): void
    {
        $this->assertNull($this->involvementFor($this->makeInvolvementPost('Winter Retreat'))->parentLink());
    }

    /**
     * @return array[] [status of the parent's post]
     */
    public static function provider_statusesThatAreNotPublished(): array
    {
        return [
            'a draft'  => ['draft'],
            'private'  => ['private'],
            'pending'  => ['pending'],
            'hidden'   => [Involvement::POST_STATUS_HIDDEN],
        ];
    }

    /**
     * @dataProvider provider_statusesThatAreNotPublished
     */
    public function test_parentLink_isNullForAParentThatIsNotPublished(string $status): void
    {
        $parent = $this->makeInvolvementPost('Winter Retreat', 0, $status);
        $child  = $this->makeInvolvementPost('Friday Dinner', $parent);

        $this->assertNull($this->involvementFor($child)->parentLink());
    }

    public function test_parentLink_aMeetingLinksToThePostItIsUnder(): void
    {
        $parent  = $this->makeInvolvementPost('Winter Retreat');
        $meeting = $this->makeMeetingPost('Friday Dinner', $parent, time() + 3600);

        $this->assertSame(
            '<a href="' . esc_url(get_permalink($parent)) . '">Winter Retreat</a>',
            $this->meetingFor($meeting)->parentLink()
        );
    }

    public function test_parentLink_aMeetingLinksToTheGroupItIsIn(): void
    {
        $edition = $this->makeMeetingPost('Winter Retreat', 0, time() + 3600, time() + 7200, 1, -900);
        $meeting = $this->makeMeetingPost('Friday Dinner', $edition, time() + 3600);

        $this->assertSame(
            '<a href="' . esc_url(get_permalink($edition)) . '">Winter Retreat</a>',
            $this->meetingFor($meeting)->parentLink()
        );
    }

    //////////////////////
    // statusNotice     //
    //////////////////////

    public function test_statusNotice_anInvolvementHasNothingToSay(): void
    {
        $this->assertNull($this->involvementFor($this->makeInvolvementPost('Winter Retreat'))->statusNotice());
    }

    public function test_statusNotice_aMeetingThatIsStillToComeHasNothingToSay(): void
    {
        $start = strtotime('2026-03-11 19:00 UTC');
        $post  = $this->makeMeetingPost('Dinner', 0, $start, $start + 3600);

        $this->assertNull($this->meetingFor($post)->statusNotice());
    }

    public function test_statusNotice_aCancelledMeetingIsAnAlert(): void
    {
        $start  = strtotime('2026-03-11 19:00 UTC');
        $post   = $this->makeMeetingPost('Dinner', 0, $start, $start + 3600, 0);
        $called = strtolower(TouchPointWP::instance()->settings->mc_name_singular);

        $notice = $this->meetingFor($post)->statusNotice();

        $this->assertSame('alert', $notice->level);
        $this->assertSame("This $called has been cancelled.", $notice->message);
    }

    public function test_statusNotice_aMeetingThatHasHappenedIsInformation(): void
    {
        $start  = strtotime('2026-03-09 19:00 UTC');
        $post   = $this->makeMeetingPost('Dinner', 0, $start, $start + 3600);
        $called = strtolower(TouchPointWP::instance()->settings->mc_name_singular);

        $notice = $this->meetingFor($post)->statusNotice();

        $this->assertSame('info', $notice->level);
        $this->assertSame("This $called has already happened.", $notice->message);
    }

    public function test_statusNotice_aCancelledMeetingIsCancelledEvenAfterItWouldHaveHappened(): void
    {
        $start = strtotime('2026-03-09 19:00 UTC');
        $post  = $this->makeMeetingPost('Dinner', 0, $start, $start + 3600, 0);

        $this->assertSame('alert', $this->meetingFor($post)->statusNotice()->level);
    }

    public function test_statusNotice_aMeetingThatIsHappeningNowHasNothingToSay(): void
    {
        $post = $this->makeMeetingPost(
            'Dinner',
            0,
            strtotime('2026-03-10 11:00 UTC'),
            strtotime('2026-03-10 13:00 UTC')
        );

        $this->assertNull($this->meetingFor($post)->statusNotice());
    }

    ////////////////////
    // childItems     //
    ////////////////////

    public function test_childItems_putsChildInvolvementsFirstThenWhatIsComingThenWhatIsOver(): void
    {
        $now    = time();
        $parent = $this->makeInvolvementPost('Winter Retreat');

        $beta     = $this->makeInvolvementPost('Beta', $parent);
        $alpha    = $this->makeInvolvementPost('Alpha', $parent);
        $later    = $this->makeMeetingPost('Later', $parent, $now + 3 * 86400, $now + 3 * 86400 + 3600);
        $soon     = $this->makeMeetingPost('Soon', $parent, $now + 86400, $now + 86400 + 3600);
        $running  = $this->makeMeetingPost('Running', $parent, $now - 3600, $now + 3600);
        $lastWeek = $this->makeMeetingPost('Last week', $parent, $now - 7 * 86400, $now - 7 * 86400 + 3600);
        $ended    = $this->makeMeetingPost('Yesterday', $parent, $now - 86400, $now - 86400 + 3600);

        $items = $this->involvementFor($parent)->childItems();

        $this->assertSame([$alpha, $beta, $running, $soon, $later], self::postIds($items->current));
        $this->assertSame([$ended, $lastWeek], self::postIds($items->past), 'The newest is first.');
    }

    public function test_childItems_aMeetingWithNoEndEndsWhenItStarts(): void
    {
        $now    = time();
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $past   = $this->makeMeetingPost('Past', $parent, $now - 3600);
        $future = $this->makeMeetingPost('Future', $parent, $now + 3600);

        $items = $this->involvementFor($parent)->childItems();

        $this->assertSame([$future], self::postIds($items->current));
        $this->assertSame([$past], self::postIds($items->past));
    }

    public function test_childItems_doesNotListAnEditionsSpanningMeeting(): void
    {
        $now     = time();
        $edition = $this->makeMeetingPost('Winter Retreat', 0, $now + 3600, $now + 7200, 1, -900);
        $spans   = $this->makeMeetingPost('Winter Retreat', $edition, $now + 3600, $now + 7200, 1, 900);
        $other   = $this->makeMeetingPost('Friday Dinner', $edition, $now + 3600, $now + 7200);
        update_post_meta($edition, Meeting::EDITION_MEETING_META_KEY, 900);

        $items = $this->meetingFor($edition)->childItems();

        $this->assertSame([$other], self::postIds($items->current));
        $this->assertSame([], self::postIds($items->past));
    }

    public function test_childItems_onlyListsPostsOfTheSameTypeUnderThisOne(): void
    {
        $parent  = $this->makeInvolvementPost('Winter Retreat');
        $child   = $this->makeInvolvementPost('Friday Dinner', $parent);
        $page    = self::factory()->post->create(['post_type' => 'page', 'post_parent' => $parent]);
        $another = $this->makeInvolvementPost('Spring Retreat');
        $this->makeInvolvementPost('Spring Dinner', $another);

        $items = $this->involvementFor($parent)->childItems();

        $this->assertSame([$child], self::postIds($items->current));
        $this->assertNotContains($page, self::postIds($items->current));
    }

    public function test_childItems_doesNotListHiddenPosts(): void
    {
        // The post that a child involvement has when its meetings are shown within its parent.
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $shown  = $this->makeInvolvementPost('Friday Dinner', $parent);
        $hidden = $this->makeInvolvementPost('Saturday Dinner', $parent, Involvement::POST_STATUS_HIDDEN);

        $items = $this->involvementFor($parent)->childItems();

        $this->assertSame([$shown], self::postIds($items->current));
        $this->assertNotContains($hidden, self::postIds($items->current));
    }

    public function test_childItems_aPostWithNoChildrenHasEmptyLists(): void
    {
        $items = $this->involvementFor($this->makeInvolvementPost('Winter Retreat'))->childItems();

        $this->assertSame([], $items->current);
        $this->assertSame([], $items->past);
    }

    public function test_childItems_aTypeThatDoesNotListChildrenHasEmptyLists(): void
    {
        $this->useTypeSettings(['hierarchical' => false, 'importMeetings' => false]);
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $this->makeInvolvementPost('Friday Dinner', $parent);

        $items = $this->involvementFor($parent)->childItems();

        $this->assertSame([], $items->current);
        $this->assertSame([], $items->past);
    }

    public function test_childItems_aTypeThatImportsMeetingsListsThemWhileTheCalendarIsOn(): void
    {
        $this->useTypeSettings(['hierarchical' => false, 'importMeetings' => true]);
        $parent  = $this->makeInvolvementPost('Winter Retreat');
        $meeting = $this->makeMeetingPost('Friday Dinner', $parent, time() + 3600);

        $this->assertSame([$meeting], self::postIds($this->involvementFor($parent)->childItems()->current));
    }

    public function test_childItems_aTypeThatImportsMeetingsDoesNotListThemWhileTheCalendarIsOff(): void
    {
        $this->setSetting('enable_meeting_cal', '');
        $this->rebuildSettingsFields();
        $this->useTypeSettings(['hierarchical' => false, 'importMeetings' => true]);
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $this->makeMeetingPost('Friday Dinner', $parent, time() + 3600);

        $this->assertSame([], $this->involvementFor($parent)->childItems()->current);
    }

    public function test_childItems_aHierarchicalTypeListsChildInvolvementsWhileTheCalendarIsOff(): void
    {
        $this->setSetting('enable_meeting_cal', '');
        $this->rebuildSettingsFields();
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Friday Dinner', $parent);

        $this->assertSame([$child], self::postIds($this->involvementFor($parent)->childItems()->current));
    }

    public function test_childItems_aChildThatIsNeitherAnInvolvementNorAMeetingIsLeftOut(): void
    {
        // A post with no involvement or meeting ID can't be made into either, and is left out rather than an error.
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Friday Dinner', $parent);
        $broken = self::factory()->post->create(['post_type' => self::POST_TYPE, 'post_parent' => $parent]);

        $items = $this->involvementFor($parent)->childItems();

        $this->assertSame([$child], self::postIds($items->current));
        $this->assertNotContains($broken, self::postIds($items->current));
    }

    ////////////////////////
    // printListItem      //
    ////////////////////////

    public function test_printListItem_printsTheItemAndSetsTheCurrentPost(): void
    {
        $parent = $this->makeInvolvementPost('Winter Retreat');
        $child  = $this->makeInvolvementPost('Friday Dinner', $parent);

        ob_start();
        $this->involvementFor($child)->printListItem();
        $html = ob_get_clean();
        $current = get_post();
        wp_reset_postdata();

        $this->assertSame($child, $current instanceof WP_Post ? $current->ID : null, 'So the template can use the post.');
        $this->assertStringContainsString('Friday Dinner', $html);
        $this->assertStringContainsString(get_permalink($child), $html);
    }

    public function test_printListItem_aMeetingIsPrintedToo(): void
    {
        $parent  = $this->makeInvolvementPost('Winter Retreat');
        $meeting = $this->makeMeetingPost('Friday Dinner', $parent, time() + 3600, time() + 7200);

        ob_start();
        $this->meetingFor($meeting)->printListItem();
        $html = ob_get_clean();
        wp_reset_postdata();

        $this->assertStringContainsString('Friday Dinner', $html);
    }
}
