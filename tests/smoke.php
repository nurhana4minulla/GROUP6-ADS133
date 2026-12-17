<?php
declare(strict_types=1);
$base = $argv[1] ?? 'http://127.0.0.1:8096';
function expect(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
}
$home = @file_get_contents("$base/index.php");
expect(is_string($home) && str_contains($home, 'Prime Pool Peninsula'), 'public home loads');
$about = @file_get_contents("$base/index.php?page=about");
expect(
    is_string($about)
    && str_contains($about, 'id="team-portfolios"')
    && str_contains($about, 'Luis Miguel Alfaro') && str_contains($about, 'https://ads-portfolio-zocw.netlify.app/')
    && str_contains($about, 'Khem M. Paliqueron') && str_contains($about, 'https://paliqueronportfolio.vercel.app/')
    && str_contains($about, 'Nurhana Aminulla') && str_contains($about, 'https://portfolio-ads-gamma.vercel.app/')
    && str_contains($about, 'Ali Hassan Sali') && str_contains($about, 'https://ila-portfolio-nine.vercel.app/')
    && str_contains($about, 'Jovel Joy Jandugan') && str_contains($about, 'https://portfolio-one-omega-t8qya186t7.vercel.app/')
    && str_contains($about, 'Thiesha Gwyneth Bagnaan') && str_contains($about, 'https://onlineportfolio-ivory.vercel.app/'),
    'about page renders seeded team portfolios'
);
$team = json_decode((string) @file_get_contents("$base/api.php?resource=team"), true);
expect(count($team['data'] ?? []) >= 6 && ($team['data'][0]['external_url'] ?? '') === 'https://ads-portfolio-zocw.netlify.app/', 'published team API returns seeded portfolios');
$portfolio = json_decode((string) @file_get_contents("$base/api.php?resource=portfolio"), true);
expect(count($portfolio['data'] ?? []) >= 10, 'published portfolio API uses seeded data');
$admin = @file_get_contents("$base/api.php?resource=requests");
expect($admin === false && str_contains($http_response_header[0] ?? '', '401'), 'private API requires login');
$search = @file_get_contents("$base/index.php?page=search&q=maintenance&type=service&fragment=results");
expect(is_string($search) && str_contains($search, 'Pool maintenance') && !str_contains($search, '<html'), 'filtered live search renders an HTML fragment');
$projects = @file_get_contents("$base/index.php?page=search&q=La%20Paz&type=portfolio");
expect(is_string($projects) && str_contains($projects, 'search-hit-illustrated') && str_contains($projects, 'La Paz Infinity Pool'), 'published project search includes thumbnails');
echo "Public home, about team portfolios, portfolio API, search, and admin access checks passed.\n";
