# Metrics

MeetAgain can push runtime metrics to a [VictoriaMetrics](https://victoriametrics.com/) collector and
show them in Grafana: response times and memory per route, database queries and time spent on other
services per request, the duration
and outcome of every background task run, queue backlogs, and Valkey, MariaDB and OPcache health. Deploys show up as markers, so a
slowdown after a release is visible at a glance.

Metrics are **off by default** and cost nothing while off. They switch on with one environment
variable, `METRICS_DSN`.

## Try it locally

The collector and Grafana are part of the dev compose file, but `just start` does not start them.

1. Start them:

    ```bash
    just dockerMetricsStart
    ```

2. Uncomment the variable from `.env.dist` into your `.env.local`:

    ```bash
    METRICS_DSN=udp://victoriametrics:8089?app=meetagain
    ```

3. Browse the site and run `just app app:task:run metrics-gauges` once or twice, then open
   [http://localhost:3001](http://localhost:3001). The MeetAgain overview opens as the home page and links to the other
   dashboards.

`just dockerMetricsStop` stops both services and keeps their data. `just stop` stops them too.

VictoriaMetrics hides the most recent 30 seconds from queries, so give new data half a minute before
it appears.

## How it works

- Points are sent as InfluxDB line protocol over UDP after the response has gone to the browser. If
  the collector is down, the points are lost and nothing else happens: no error, no log line, no
  slower page.
- The `app` parameter of the DSN tags every point, so several sites can share one collector.
- Only route names, host names, numbers and a few fixed classes are sent: the status class, the area
  (public, admin, api), the page language, the kind of visitor (browser, search engine, AI agent, bot)
  and whether a cached page was a hit. URLs, query strings, IPs, user ids and user agents never are.
- The dashboards live in `docker/metrics/grafana/dashboards/`, one per question: overview, pages,
  background work, server and bots. To change one, edit it in Grafana, export the JSON, and commit the
  file.
- The memory of web containers is read from [cAdvisor](https://github.com/google/cadvisor) series, as a
  Kubernetes cluster provides them. Without them those panels stay empty.
- Every block by the security chain sends a `security_block` point tagged with the detector that
  blocked (`fuse`, `not_found`, ...) and whether the IP or only the session was blocked. The bots
  dashboard draws it as a red marker. Requests the block then turns away are tagged
  with the route `_blocked`, so a burst of `_none` (no route matched) that ends in a marker and turns
  into `_blocked` is a probing bot being stopped.

## Reading the data from the command line

`bin/tools/bin/metrics` is a read-only client for the collected series. Against the local stack it
works without configuration:

```bash
bin/tools/bin/metrics health
bin/tools/bin/metrics report performance --since 24h
bin/tools/bin/metrics query 'sum by (route) (count_over_time(http_request_duration_ms[1h]))'
```

The reports (`daily`, `issues`, `performance`, `deploy`, `probes`) each run a set of queries and print
one condensed answer; `metrics --help` lists every command. `performance` takes `--match label=value`,
for example `--match locale=de`, as often as needed. To read a production collector, put
`BACKEND=grafana`, its `URL` and a Grafana service-account `TOKEN` (role Viewer) into
`config/tools/metrics.local`. The tool then queries through Grafana's datasource proxy, so the
collector itself never has to be reachable. The reports use MetricsQL functions, so they need
VictoriaMetrics rather than plain Prometheus.

## Adding a gauge

Gauges are collected every minute by the `metrics-gauges` task while metrics are enabled. Implement
`App\Metrics\GaugeInterface` and yield `App\Metrics\Point`s. The interface is auto-tagged, so no
configuration is needed, and plugins can add gauges the same way. A gauge that throws is skipped for
that run and reported as a warning in the task's run log (**Admin > Logs > Tasks**). `modules/email/src/Internal/Metrics/EmailQueueGauge.php` is a short example.

A point's measurement and field names become the metric name in VictoriaMetrics: `new Point('email_queue',
['pending' => 3])` is queried as `email_queue_pending`. A backlog sent as `<name>_queue` with a `pending`
field shows up in the queue panels by itself. Keep tag values few and bounded - a tag that
takes a new value per request or per user creates a new series each time.

## Labelling a route that is not a page

Route labels starting with `_` are left out of every speed and traffic panel. Give a health check or
another machine endpoint such a label, so its calls do not hide the real visitors. Server errors under
such a label are not counted as problems either, except under `_health`:

```php
#[Route('/health', defaults: [TerminateSubscriber::ROUTE_ATTRIBUTE => '_health'])]
```

## Reporting a failure

Server errors and failed tasks are counted already. When your code handles a failure without either,
report it, and it shows up on the overview under the name you give as `source`:

```php
$this->recorder->add(new Point('failure', ['value' => 1], ['source' => 'weather-import']));
```

`App\Metrics\Recorder` is a service, and does nothing while metrics are off.

## Production

Run VictoriaMetrics wherever suits your setup, with `-influxListenAddr=:8089` so it accepts the UDP
stream. Set `METRICS_DSN` to its address and point Grafana at it as a Prometheus data source. Call
`bin/console app:metrics:deploy-marker --rev=<revision>` at the end of your deploy to get deploy
markers.
