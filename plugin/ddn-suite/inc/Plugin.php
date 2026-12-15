<?php
/**
 * Contenedor mínimo del plugin: construye los servicios y los arranca.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite;

use DiarioDelNorte\Suite\Activity\Admin\ActivityPage;
use DiarioDelNorte\Suite\Activity\ActivityRecorder;
use DiarioDelNorte\Suite\Activity\ActivityRepository;
use DiarioDelNorte\Suite\Activity\AuthorReportRepository;
use DiarioDelNorte\Suite\Activity\Install\CapabilityInstaller as ActivityCapabilityInstaller;
use DiarioDelNorte\Suite\Admin\Menu;
use DiarioDelNorte\Suite\Admin\SessionDuration;
use DiarioDelNorte\Suite\Analytics\Admin\ReadershipPage;
use DiarioDelNorte\Suite\Analytics\Install\CapabilityInstaller as StatsCapabilityInstaller;
use DiarioDelNorte\Suite\Analytics\PageviewRecorder;
use DiarioDelNorte\Suite\Analytics\PageviewRepository;
use DiarioDelNorte\Suite\Analytics\ReadershipRepository;
use DiarioDelNorte\Suite\Analytics\TrackingController;
use DiarioDelNorte\Suite\Ads\Admin\CampaignsPage;
use DiarioDelNorte\Suite\Ads\AdblockWall;
use DiarioDelNorte\Suite\Ads\AdRenderer;
use DiarioDelNorte\Suite\Ads\CampaignRepository;
use DiarioDelNorte\Suite\Ads\CampaignSelector;
use DiarioDelNorte\Suite\Ads\ClickController;
use DiarioDelNorte\Suite\Ads\Install\CapabilityInstaller as AdsCapabilityInstaller;
use DiarioDelNorte\Suite\Ads\StatsRepository;
use DiarioDelNorte\Suite\Ads\ZoneController;
use DiarioDelNorte\Suite\Calendar\Admin\CalendarPage;
use DiarioDelNorte\Suite\Calendar\CalendarRepository;
use DiarioDelNorte\Suite\Install\Installer;
use DiarioDelNorte\Suite\Media\UploadConverter;
use DiarioDelNorte\Suite\Push\Admin\PushPage;
use DiarioDelNorte\Suite\Push\AppBridge;
use DiarioDelNorte\Suite\Push\AppStatsController;
use DiarioDelNorte\Suite\Push\AppStatsRepository;
use DiarioDelNorte\Suite\Push\AutoSender;
use DiarioDelNorte\Suite\Cache\Warmer;
use DiarioDelNorte\Suite\Push\FcmClient;
use DiarioDelNorte\Suite\Push\Install\CapabilityInstaller as PushCapabilityInstaller;
use DiarioDelNorte\Suite\Push\Sender;
use DiarioDelNorte\Suite\PrintEdition\EditionPostType;
use DiarioDelNorte\Suite\PrintEdition\EditionRepository;
use DiarioDelNorte\Suite\Radio\Admin\RadioPage;
use DiarioDelNorte\Suite\Radio\Install\CapabilityInstaller as RadioCapabilityInstaller;
use DiarioDelNorte\Suite\Radio\RadioController;
use DiarioDelNorte\Suite\Radio\RadioMeta;
use DiarioDelNorte\Suite\Radio\RadioPlayer;
use DiarioDelNorte\Suite\Radio\RadioSettings;
use DiarioDelNorte\Suite\Radio\RadioStats;
use DiarioDelNorte\Suite\Subscribers\Subscribers;
use DiarioDelNorte\Suite\Updater\GitHubUpdater;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	private static ?Plugin $instance = null;

	private function __construct() {}

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	public function boot(): void {
		add_action( 'init', array( Installer::class, 'maybe_upgrade' ) );

		( new GitHubUpdater( DDN_SUITE_VERSION ) )->register();

		// La sesión de wp-admin no debe cerrarse a los pocos días por no
		// haber marcado «Recuérdame»: hay que registrarlo ya (no dentro de
		// is_admin(), más abajo), porque el filtro aplica también al
		// iniciar sesión desde wp-login.php.
		( new SessionDuration() )->register();

		// Imágenes HEIC/TIFF/BMP/WebP/AVIF: se convierten a JPG/PNG al subirlas.
		( new UploadConverter() )->register();

		// Los módulos de Publicidad, Radio, Actividad y Estadísticas solo se abren al rol Administrador.
		( new AdsCapabilityInstaller() )->ensure();
		( new RadioCapabilityInstaller() )->ensure();
		( new ActivityCapabilityInstaller() )->ensure();
		( new StatsCapabilityInstaller() )->ensure();
		( new PushCapabilityInstaller() )->ensure();

		// La app móvil: adaptación del sitio dentro de ella.
		( new AppBridge() )->register();
		$app_stats = new AppStatsRepository();
		$app_stats->register();
		( new AppStatsController( $app_stats ) )->register();

		// Notificaciones: fuera de is_admin(), porque se publica también por REST y cron.
		$push_client = new FcmClient();
		$push_sender = new Sender( $push_client );
		( new AutoSender( $push_sender ) )->register();
		( new Warmer() )->register();

		$activity_repo = new ActivityRepository();
		( new ActivityRecorder( $activity_repo ) )->register();

		$campaigns = new CampaignRepository();
		$stats     = new StatsRepository();
		$renderer  = new AdRenderer();
		$selector  = new CampaignSelector();

		( new ZoneController( $campaigns, $selector, $renderer, $stats ) )->register();
		( new ClickController( $campaigns, $stats ) )->register();
		( new AdblockWall() )->register();

		( new PageviewRecorder() )->register();
		( new TrackingController() )->register();
		( new PageviewRepository() )->register();

		( new EditionPostType() )->register();
		( new EditionRepository() )->register();

		( new Subscribers() )->boot();

		$radio_settings = new RadioSettings();
		$radio_stats    = new RadioStats();
		$radio_stats->register();
		( new RadioPlayer( $radio_settings ) )->register();
		( new RadioController( $radio_settings, new RadioMeta(), $radio_stats ) )->register();

		if ( is_admin() ) {
			$calendar_page  = new CalendarPage( new CalendarRepository() );
			$campaigns_page = new CampaignsPage( $campaigns, $stats );
			$radio_page     = new RadioPage( $radio_settings, $radio_stats );
			$activity_page  = new ActivityPage( $activity_repo, new AuthorReportRepository() );
			$stats_page     = new ReadershipPage( new ReadershipRepository() );
			( new Menu( $calendar_page, $campaigns_page, $radio_page, $activity_page, $stats_page ) )->register();
			( new PushPage( $push_client, $push_sender, $app_stats ) )->register();
		}
	}
}
