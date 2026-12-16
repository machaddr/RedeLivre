<?php

declare(strict_types=1);

namespace RedeLivre\Models;

use PDO;

/** Profile highlights, profile lists and the mobile API share these visibility rules. */
final class ProfileConnections
{
    public const PAGE_SIZE = 24;

    public function __construct(private PDO $pdo)
    {
    }

    /** A null count means that the viewer cannot open that list. */
    public function counts(array $profile, ?int $viewerId): array
    {
        $id = (int)$profile['id'];
        $self = $id === $viewerId;
        $visibleSpaces = SpaceRepository::VISIBLE_IDS;
        $query = $this->pdo->prepare(<<<SQL
            SELECT
              (SELECT COUNT(*) FROM user_follows WHERE followed_user_id = :target) AS followers,
              (SELECT COUNT(*) FROM user_follows WHERE follower_id = :source) AS following,
              (SELECT COUNT(*) FROM space_followers
               WHERE user_id = :user AND space_id IN ($visibleSpaces)) AS spaces_followed
            SQL);
        $query->execute(['target' => $id, 'source' => $id, 'user' => $id, 'space_viewer' => $viewerId]);
        $row = $query->fetch();
        return [
            'followers' => $self || !empty($profile['show_followers']) ? (int)$row['followers'] : null,
            'following' => $self || !empty($profile['show_following']) ? (int)$row['following'] : null,
            'spaces_followed' => $self || !empty($profile['show_followed_spaces']) ? (int)$row['spaces_followed'] : null,
        ];
    }

    public function people(int $profileId, bool $followers, int $offset): array
    {
        [$person, $profile] = $followers
            ? ['follower_id', 'followed_user_id']
            : ['followed_user_id', 'follower_id'];
        $query = $this->pdo->prepare(<<<SQL
            SELECT u.username, u.display_name, u.profile_image_path, u.bio, f.created_at
            FROM user_follows f JOIN users u ON u.id = f.$person
            WHERE f.$profile = :user ORDER BY f.created_at DESC, f.id DESC
            LIMIT :limit OFFSET :offset
            SQL);
        $query->bindValue(':user', $profileId, PDO::PARAM_INT);
        return $this->page($query, $offset);
    }

    public function spaces(int $profileId, ?int $viewerId, int $offset): array
    {
        $visible = SpaceRepository::VISIBLE_IDS;
        $query = $this->pdo->prepare(<<<SQL
            SELECT s.name, s.slug, s.visibility, s.image_path, sf.created_at,
                   owner.username AS owner_username, owner.federation_node_id AS owner_node,
                   (SELECT COUNT(*) FROM space_followers WHERE space_id = s.id) AS followers_count
            FROM space_followers sf
            JOIN spaces s ON s.id = sf.space_id
            JOIN users owner ON owner.id = s.owner_id
            WHERE sf.user_id = :user AND s.id IN ($visible)
            ORDER BY sf.created_at DESC, s.id DESC LIMIT :limit OFFSET :offset
            SQL);
        $query->bindValue(':user', $profileId, PDO::PARAM_INT);
        $query->bindValue(':space_viewer', $viewerId, $viewerId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        return $this->page($query, $offset);
    }

    private function page(\PDOStatement $query, int $offset): array
    {
        $query->bindValue(':limit', self::PAGE_SIZE, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);
        $query->execute();
        return $query->fetchAll();
    }
}
