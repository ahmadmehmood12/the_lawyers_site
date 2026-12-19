<?php

namespace App\Swagger;

/**
 * Google Analytics events from the mobile app (docs/Features/Google-Analytics.md).
 *
 * @OA\Post(
 *     path="/api/v1/analytics/events",
 *     summary="Send app analytics events",
 *     description="Screen views and taps from the app, forwarded by the server to Google Analytics 4 through the Measurement Protocol (queued; the API secret never ships in the app). Works for guests; with a bearer token the account type is added as a user property. Send the headers X-Analytics-Client-Id (random ID kept per install, 8–64 characters), X-Analytics-Session-Id (session start, Unix seconds), X-App-Platform (ios|android) and X-App-Version on this and every other API call: successful actions (case created, booking, sign-up…) are then sent to Google Analytics by the server with no extra call. When analytics is off in Admin, Settings, Google Analytics the call still answers 202 with enabled=false and sends nothing. Throttled 60/min.",
 *     operationId="analyticsEventsStore",
 *     tags={"Analytics"},
 *
 *     @OA\Parameter(name="X-Analytics-Client-Id", in="header", required=true, description="Random per-install ID", @OA\Schema(type="string", example="3f2c9a7e-6b1d-4c2a-9e8f-0a1b2c3d4e5f")),
 *     @OA\Parameter(name="X-Analytics-Session-Id", in="header", required=false, description="Session start time in Unix seconds", @OA\Schema(type="string", example="1766130000")),
 *     @OA\Parameter(name="X-App-Platform", in="header", required=false, @OA\Schema(type="string", enum={"ios", "android"})),
 *     @OA\Parameter(name="X-App-Version", in="header", required=false, @OA\Schema(type="string", example="1.0.0")),
 *
 *     @OA\RequestBody(
 *         required=true,
 *         description="1–25 events. Names: letters, digits and underscores, start with a letter, at most 40 characters, not reserved by GA (first_open, session_start…). Up to 25 params each, scalar values, strings cut to 100 characters. Never send names, emails or phone numbers.",
 *
 *         @OA\JsonContent(
 *             required={"events"},
 *
 *             @OA\Property(property="events", type="array",
 *
 *                 @OA\Items(type="object", required={"name"},
 *
 *                     @OA\Property(property="name", type="string", example="page_view"),
 *                     @OA\Property(property="params", type="object", example={"page_title": "LawyerProfile", "page_location": "app://munsifi/LawyerProfile"})
 *                 )
 *             )
 *         )
 *     ),
 *
 *     @OA\Response(
 *         response=202,
 *         description="Accepted (queued for Google Analytics), or analytics is off",
 *
 *         @OA\JsonContent(
 *             type="object",
 *
 *             @OA\Property(property="status", type="string", example="Success"),
 *             @OA\Property(property="timestamp", type="string", example="2026-12-19 10:00:00"),
 *             @OA\Property(property="message", type="string", example="Accepted"),
 *             @OA\Property(property="data", type="object",
 *                 @OA\Property(property="accepted", type="integer", example=2),
 *                 @OA\Property(property="enabled", type="boolean", example=true)
 *             )
 *         )
 *     ),
 *
 *     @OA\Response(
 *         response=422,
 *         description="Validation error",
 *
 *         @OA\JsonContent(
 *             type="object",
 *
 *             @OA\Property(property="status", type="string", example="Failed"),
 *             @OA\Property(property="message", type="string", example="This event name is reserved by Google Analytics."),
 *             @OA\Property(property="timestamp", type="string", example="2026-12-19 10:00:00"),
 *             @OA\Property(property="errors", type="object",
 *                 @OA\Property(property="events.0.name", type="array", @OA\Items(type="string", example="This event name is reserved by Google Analytics."))
 *             )
 *         )
 *     ),
 *
 *     @OA\Response(
 *         response=429,
 *         description="Too many requests",
 *
 *         @OA\JsonContent(
 *             type="object",
 *
 *             @OA\Property(property="status", type="string", example="Failed"),
 *             @OA\Property(property="message", type="string", example="Too Many Attempts."),
 *             @OA\Property(property="timestamp", type="string", example="2026-12-19 10:00:00")
 *         )
 *     ),
 *
 *     @OA\Response(
 *         response=500,
 *         description="Internal Server Error",
 *
 *         @OA\JsonContent(
 *             type="object",
 *
 *             @OA\Property(property="status", type="string", example="Failed"),
 *             @OA\Property(property="message", type="string", example="Something went wrong"),
 *             @OA\Property(property="timestamp", type="string", example="2026-12-19 10:00:00")
 *         )
 *     )
 * )
 */
class AnalyticsEventControllerDocs {}
