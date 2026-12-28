<?php

declare(strict_types=1);

namespace Wemart\Painel\Metrics;

/**
 * Catálogo dos tipos de resultado.
 *
 * Cada tipo reúne nomes de ação que medem A MESMA conversão, em ordem de preferência.
 * Apenas UM deles é lido por campanha: a Meta devolve o mesmo evento em várias ações
 * (ex.: "lead" já inclui "onsite_conversion.lead_grouped"), e somá-las duplicaria resultados.
 */
final class ResultTypes
{
    public const REACH = 'reach';
    public const IMPRESSIONS = 'impressions';
    public const THRUPLAY = 'thruplay';

    /** @var array<string,array{0:string,1:string[]}> chave => [rótulo, ações] */
    private const TYPES = [
        'lead' => ['Leads', ['lead', 'onsite_conversion.lead_grouped', 'offsite_conversion.fb_pixel_lead', 'leadgen_grouped', 'leadgen.other', 'onsite_web_lead']],
        'conversation' => ['Conversas iniciadas', ['onsite_conversion.messaging_conversation_started_7d']],
        'purchase' => ['Compras', ['omni_purchase', 'purchase', 'offsite_conversion.fb_pixel_purchase', 'onsite_conversion.purchase', 'onsite_web_purchase', 'onsite_web_app_purchase', 'web_in_store_purchase', 'app_custom_event.fb_mobile_purchase']],
        'complete_registration' => ['Cadastros concluídos', ['omni_complete_registration', 'complete_registration', 'offsite_conversion.fb_pixel_complete_registration', 'app_custom_event.fb_mobile_complete_registration']],
        'add_to_cart' => ['Adições ao carrinho', ['omni_add_to_cart', 'add_to_cart', 'offsite_conversion.fb_pixel_add_to_cart', 'app_custom_event.fb_mobile_add_to_cart']],
        'initiate_checkout' => ['Finalizações de compra iniciadas', ['omni_initiated_checkout', 'initiate_checkout', 'offsite_conversion.fb_pixel_initiate_checkout', 'app_custom_event.fb_mobile_initiated_checkout']],
        'add_payment_info' => ['Dados de pagamento adicionados', ['add_payment_info', 'offsite_conversion.fb_pixel_add_payment_info']],
        'add_to_wishlist' => ['Adições à lista de desejos', ['add_to_wishlist', 'offsite_conversion.fb_pixel_add_to_wishlist']],
        'view_content' => ['Visualizações de conteúdo', ['omni_view_content', 'view_content', 'offsite_conversion.fb_pixel_view_content', 'app_custom_event.fb_mobile_content_view']],
        'search' => ['Pesquisas', ['omni_search', 'search', 'offsite_conversion.fb_pixel_search']],
        'contact' => ['Contatos', ['contact_total', 'contact_website', 'contact_mobile_app', 'contact_offline']],
        'schedule' => ['Agendamentos', ['schedule_total', 'schedule_website', 'schedule_mobile_app', 'schedule_offline']],
        'submit_application' => ['Inscrições enviadas', ['submit_application_total', 'submit_application_website', 'submit_application_mobile_app']],
        'subscribe' => ['Assinaturas', ['subscribe_total', 'subscribe_website', 'subscribe_mobile_app']],
        'start_trial' => ['Testes gratuitos iniciados', ['start_trial_total', 'start_trial_website', 'start_trial_mobile_app']],
        'find_location' => ['Buscas por localização', ['find_location_total', 'find_location_website']],
        'donate' => ['Doações', ['donate_total', 'donate_website']],
        'custom_event' => ['Eventos personalizados', ['offsite_conversion.fb_pixel_custom']],
        'link_click' => ['Cliques no link', ['link_click']],
        'landing_page_view' => ['Visualizações da página de destino', ['landing_page_view', 'omni_landing_page_view']],
        'post_engagement' => ['Engajamentos com a publicação', ['post_engagement']],
        'page_engagement' => ['Engajamentos com a página', ['page_engagement']],
        'post_reaction' => ['Reações', ['post_reaction']],
        'comment' => ['Comentários', ['comment']],
        'post_share' => ['Compartilhamentos', ['post']],
        'post_save' => ['Salvamentos', ['onsite_conversion.post_save']],
        'page_like' => ['Curtidas na página', ['like']],
        'video_view' => ['Visualizações de vídeo (3 s)', ['video_view']],
        'app_install' => ['Instalações do app', ['omni_app_install', 'mobile_app_install', 'app_install']],
        'event_response' => ['Respostas ao evento', ['rsvp']],
        'call' => ['Ligações', ['click_to_call_native_20s_call_connect', 'click_to_call_native_call_placed', 'click_to_call_call_confirm']],
        'profile_visit' => ['Visitas ao perfil do Instagram', ['instagram_profile_visit', 'onsite_conversion.instagram_profile_visit', 'profile_visit', 'profile_visit_view']],
        'messaging_follow' => ['Assinaturas de mensagens', ['onsite_conversion.messaging_user_subscribed']],
        self::THRUPLAY => ['ThruPlays', []],
        self::REACH => ['Alcance', []],
        self::IMPRESSIONS => ['Impressões', []],
    ];

    /** Evento do pixel/conjunto (promoted_object.custom_event_type) => tipo. */
    private const EVENTS = [
        'LEAD' => 'lead', 'PURCHASE' => 'purchase', 'COMPLETE_REGISTRATION' => 'complete_registration',
        'ADD_TO_CART' => 'add_to_cart', 'INITIATED_CHECKOUT' => 'initiate_checkout', 'ADD_PAYMENT_INFO' => 'add_payment_info',
        'ADD_TO_WISHLIST' => 'add_to_wishlist', 'CONTENT_VIEW' => 'view_content', 'SEARCH' => 'search', 'CONTACT' => 'contact',
        'SCHEDULE' => 'schedule', 'SUBMIT_APPLICATION' => 'submit_application', 'SUBSCRIBE' => 'subscribe',
        'START_TRIAL' => 'start_trial', 'FIND_LOCATION' => 'find_location', 'DONATE' => 'donate', 'OTHER' => 'custom_event',
    ];

    /** Meta de otimização do conjunto => tipo. Metas ausentes não têm equivalência segura. */
    private const GOALS = [
        'LEAD_GENERATION' => 'lead', 'QUALITY_LEAD' => 'lead', 'CONVERSATIONS' => 'conversation',
        'MESSAGING_PURCHASE_CONVERSION' => 'purchase', 'LINK_CLICKS' => 'link_click', 'LANDING_PAGE_VIEWS' => 'landing_page_view',
        'POST_ENGAGEMENT' => 'post_engagement', 'PAGE_LIKES' => 'page_like', 'APP_INSTALLS' => 'app_install',
        'EVENT_RESPONSES' => 'event_response', 'QUALITY_CALL' => 'call', 'THRUPLAY' => self::THRUPLAY,
        'VISIT_INSTAGRAM_PROFILE' => 'profile_visit', 'PROFILE_VISIT' => 'profile_visit',
        'REACH' => self::REACH, 'IMPRESSIONS' => self::IMPRESSIONS,
    ];

    /** @return string[] tipos lidos em "actions" */
    public static function conversionKeys(): array
    {
        return array_keys(array_filter(self::TYPES, static fn (array $type): bool => $type[1] !== []));
    }

    /** @return array{key:string,label:string,per_mille:bool} */
    public static function describe(string $key): array
    {
        return ['key' => $key, 'label' => self::label($key), 'per_mille' => self::isPerMille($key)];
    }

    /** Alcance e impressões são cobrados por mil, como no Gerenciador de Anúncios. */
    public static function isPerMille(string $key): bool
    {
        return $key === self::REACH || $key === self::IMPRESSIONS;
    }

    private static function label(string $key): string
    {
        if (isset(self::TYPES[$key])) {
            return self::TYPES[$key][0];
        }
        if (preg_match('/^offsite_conversion\.custom\.(\d+)$/', $key, $match) === 1) {
            return 'Conversão personalizada ' . $match[1];
        }
        $name = preg_replace('/^(offsite_conversion\.(fb_pixel_)?|onsite_conversion\.|app_custom_event\.(fb_mobile_)?|omni_)/', '', $key) ?? $key;
        return 'Outro evento: ' . str_replace(['_', '.'], ' ', $name);
    }

    public static function fromAction(string $actionType): string
    {
        foreach (self::TYPES as $key => [, $actions]) {
            if (in_array($actionType, $actions, true)) {
                return $key;
            }
        }
        return $actionType;
    }

    /** Traduz o "indicator" do campo oficial results (ex.: "actions:lead" ou "reach"). */
    public static function fromIndicator(string $indicator): string
    {
        $name = strpos($indicator, ':') !== false ? substr($indicator, strrpos($indicator, ':') + 1) : $indicator;
        if (in_array($name, ['video_thruplay_watched_actions', 'thruplay'], true)) {
            return self::THRUPLAY;
        }
        return self::fromAction($name);
    }

    /** @return string[] */
    public static function actions(string $key): array
    {
        if (isset(self::TYPES[$key])) {
            return self::TYPES[$key][1];
        }
        return [$key];
    }

    /**
     * Tipo de resultado de um conjunto de anúncios, ou null quando não há equivalência segura.
     *
     * @param array<string,mixed> $adset
     */
    public static function fromAdset(array $adset): ?string
    {
        $goal = (string) ($adset['optimization_goal'] ?? '');
        $promoted = (array) ($adset['promoted_object'] ?? []);
        if (in_array($goal, ['OFFSITE_CONVERSIONS', 'VALUE'], true)) {
            if (!empty($promoted['custom_conversion_id'])) {
                return 'offsite_conversion.custom.' . $promoted['custom_conversion_id'];
            }
            $event = (string) ($promoted['custom_event_type'] ?? ($goal === 'VALUE' ? 'PURCHASE' : ''));
            return self::EVENTS[$event] ?? null;
        }
        return self::GOALS[$goal] ?? null;
    }

    public static function isValidKey(string $key): bool
    {
        return isset(self::TYPES[$key]) || preg_match('/^[a-z][a-z0-9_.]{1,150}$/i', $key) === 1;
    }
}
