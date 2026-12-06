<?php
/**
 * A list of posts, newest first: each with its date, title, excerpt and tags, and its Open Graph
 * image as a thumbnail when it has one.
 *
 * @var \App\View\AppView $this
 * @var list<array{title: string, url: string, date: string|null, excerpt: string|null, tags: list<string>, image: array<string, mixed>|null}> $posts
 */
if (empty($posts)) {
    return;
}
?>
<div class="posts my-4">
<?php foreach ($posts as $item) : ?>
    <article class="post-item">
<?php if ($item['image']) : ?>
        <a class="post-thumb" href="<?= h($item['url']) ?>" tabindex="-1" aria-hidden="true">
            <?= $this->element('image', ['image' => $item['image'], 'class' => 'post-thumb-image', 'sizes' => $this->Image->sizes($item['image'], [], '200px')]) ?>
        </a>
<?php endif; ?>
        <div class="post-text">
            <?= $this->element('post_date', ['date' => $item['date']]) ?>
            <h3 class="post-title"><a href="<?= h($item['url']) ?>"><?= h($item['title']) ?></a></h3>
<?php if ($item['excerpt']) : ?>
            <p class="post-excerpt"><?= h($item['excerpt']) ?></p>
<?php endif; ?>
<?php if ($item['tags']) : ?>
            <p class="post-tags"><?php foreach ($item['tags'] as $tag) : ?><span class="post-tag"><?= h($tag) ?></span><?php endforeach; ?></p>
<?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>
</div>
