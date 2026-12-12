/**
 * Landing 3D story — optional WebGL renderer for a real .glb bag model.
 * Built to theme/js/landing-gl.min.js (npm run production) and loaded lazily by
 * theme/js/landing-3d.js only when a product has a model set. Exposes window.GLLP3D.
 */
import {
	WebGLRenderer,
	Scene,
	PerspectiveCamera,
	PMREMGenerator,
	Box3,
	Vector3,
	Group,
	ACESFilmicToneMapping,
	SRGBColorSpace,
	DirectionalLight,
} from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';

const FOV = 30;
const UNIT = 1.6; // the model is normalised so its largest side is UNIT

function mount(canvas, url) {
	return new Promise((resolve, reject) => {
		let renderer;
		try {
			renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
		} catch (e) {
			reject(e);
			return;
		}
		renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
		renderer.outputColorSpace = SRGBColorSpace;
		renderer.toneMapping = ACESFilmicToneMapping;
		renderer.toneMappingExposure = 1.05;

		const scene = new Scene();
		const pmrem = new PMREMGenerator(renderer);
		scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
		const key = new DirectionalLight(0xffffff, 1.2);
		key.position.set(2, 3, 4);
		scene.add(key);

		const camera = new PerspectiveCamera(FOV, 1, 0.01, 100);
		const pivot = new Group();
		scene.add(pivot);

		let last = '';
		let w = 0;
		let h = 0;
		function resize() {
			w = canvas.clientWidth;
			h = canvas.clientHeight;
			if (!w || !h) return;
			renderer.setSize(w, h, false);
			camera.aspect = w / h;
			camera.updateProjectionMatrix();
			last = '';
		}

		new GLTFLoader().load(
			url,
			(gltf) => {
				const model = gltf.scene;
				const box = new Box3().setFromObject(model);
				const size = box.getSize(new Vector3());
				const center = box.getCenter(new Vector3());
				const inner = new Group();
				model.position.sub(center);
				inner.add(model);
				inner.scale.setScalar(UNIT / Math.max(size.x, size.y, size.z, 1e-6));
				pivot.add(inner);
				resize();
				window.addEventListener('resize', resize);

				resolve({
					/**
					 * @param {{angle:number, rx:number, fit:number}} st angle/rx in degrees, fit = on-screen px the model should span
					 */
					render(st) {
						const sig = [st.angle.toFixed(2), st.rx.toFixed(2), Math.round(st.fit), w, h].join('|');
						if (sig === last || !h) return;
						last = sig;
						pivot.rotation.y = (st.angle * Math.PI) / 180;
						pivot.rotation.x = (st.rx * Math.PI) / 180;
						// distance at which UNIT world units cover st.fit pixels of the canvas height
						const visible = (UNIT * h) / Math.max(st.fit, 1);
						const dist = visible / (2 * Math.tan(((FOV / 2) * Math.PI) / 180));
						camera.position.set(0, dist * 0.08, dist);
						camera.lookAt(0, 0, 0);
						renderer.render(scene, camera);
					},
					resize,
				});
			},
			undefined,
			reject
		);
	});
}

window.GLLP3D = { mount };
