package ma.lab14.springbackend.controller;

import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RestController;

import java.util.List;
import java.util.Map;
import java.util.concurrent.ThreadLocalRandom;

/**
 * Routes de démonstration utilisées pour générer du trafic et des incidents (étape 18).
 */
@RestController
@RequestMapping("/api")
public class DemoController {

    private static final Logger log = LoggerFactory.getLogger(DemoController.class);

    @GetMapping("/hello")
    public Map<String, String> hello() {
        log.info("GET /api/hello status=200");
        return Map.of("message", "Hello from Spring Boot backend");
    }

    @GetMapping("/products")
    public List<Map<String, Object>> products() {
        log.info("GET /api/products status=200");
        return List.of(
                Map.of("id", 1, "name", "Clavier", "price", 29.9),
                Map.of("id", 2, "name", "Souris", "price", 19.9),
                Map.of("id", 3, "name", "Ecran", "price", 189.0)
        );
    }

    @GetMapping("/users")
    public Map<String, Object> users() {
        log.info("GET /api/users status=200");
        return Map.of("count", 3, "users", List.of("alice", "bob", "carol"));
    }

    @GetMapping("/report")
    public Map<String, Object> report() {
        long total = 0;
        for (int i = 0; i < 200_000; i++) {
            total += i % 7;
        }
        log.info("GET /api/report status=200 total={}", total);
        return Map.of("report", "sales_by_city", "total", total);
    }

    @GetMapping("/slow")
    public Map<String, Object> slow() throws InterruptedException {
        long delay = 200 + ThreadLocalRandom.current().nextLong(800);
        Thread.sleep(delay);
        log.info("GET /api/slow status=200 delay_ms={}", delay);
        return Map.of("message", "slow response", "delay_ms", delay);
    }

    /**
     * Étape 18 - Scénario 2 : route provoquant volontairement une NullPointerException.
     */
    @GetMapping("/error")
    public Map<String, Object> error() {
        String value = null;
        // NullPointerException intentionnelle
        return Map.of("length", value.length());
    }

    /**
     * Exercice 2 (étape 19) : consomme de la mémoire heap pour tester l'alerte > 85 %.
     * Appeler plusieurs fois /api/memory?mb=50 puis /api/memory/release.
     */
    private static final java.util.List<byte[]> MEMORY_HOG = new java.util.ArrayList<>();

    @GetMapping("/memory")
    public Map<String, Object> allocate(@org.springframework.web.bind.annotation.RequestParam(defaultValue = "50") int mb) {
        MEMORY_HOG.add(new byte[mb * 1024 * 1024]);
        long usedMb = (Runtime.getRuntime().totalMemory() - Runtime.getRuntime().freeMemory()) / (1024 * 1024);
        long maxMb = Runtime.getRuntime().maxMemory() / (1024 * 1024);
        log.warn("Memory allocated chunks={} used_mb={} max_mb={}", MEMORY_HOG.size(), usedMb, maxMb);
        return Map.of("chunks", MEMORY_HOG.size(), "used_mb", usedMb, "max_mb", maxMb);
    }

    @GetMapping("/memory/release")
    public Map<String, Object> release() {
        MEMORY_HOG.clear();
        System.gc();
        log.info("Memory released");
        return Map.of("released", true);
    }
}
