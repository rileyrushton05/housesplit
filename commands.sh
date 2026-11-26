# HouseSplit commands
# all run in Cloud Shell, one at a time, from the housesplit folder
#
# made in the GCP Console first:
#   Artifact Registry repo: housesplit, Docker, region australia-southeast1
#   GKE Standard cluster: housesplit, zonal australia-southeast1-a, 2 x e2-medium nodes, 20GB boot disks


### one-time setup

# your GCP project id (the one the registry and cluster are in), set in each new terminal
PROJECT_ID=your-project-id

# use that project
gcloud config set project $PROJECT_ID

# let docker push to Artifact Registry in australia-southeast1
gcloud auth configure-docker australia-southeast1-docker.pkg.dev

# get the code
git clone https://github.com/rileyrushton05/housesplit.git
cd housesplit

# make the settings and secret files (both git-ignored), then set the db passwords in the editor
cp .env.example .env
cp k8s/secret.env.example k8s/secret.env
cloudshell edit k8s/secret.env

# the image names point at my old project (infs3208-505206), swap in yours
sed -i "s/infs3208-505206/$PROJECT_ID/" .env k8s/*.yaml

# registry address the images are named with (same as IMAGE_REGISTRY in .env), set in each new terminal
REGISTRY=australia-southeast1-docker.pkg.dev/$PROJECT_ID/housesplit

# build the 4 app images (version from APP_VERSION in .env) and push them to the registry.
# cloud shell sometimes has registry connections refused, so retry until it's all pushed
docker compose build
until docker compose push core-api insights-api worker web; do sleep 5; done

# build and push core-api 1.1.0 for the rolling update demo
APP_VERSION=1.1.0 docker compose build core-api
until APP_VERSION=1.1.0 docker compose push core-api; do sleep 5; done

# check the images are in the registry (--include-tags shows 1.0.0 / 1.1.0)
gcloud artifacts docker images list $REGISTRY --include-tags


### each session: deploy

# point kubectl at the cluster (same as the Console's Connect button)
gcloud container clusters get-credentials housesplit --zone australia-southeast1-a

# check both nodes are Ready
kubectl get nodes

# create the db passwords secret from the key=value lines in k8s/secret.env
kubectl create secret generic housesplit-secret --from-env-file=k8s/secret.env

# put init.sql in a configmap, the db pod runs it on first start to make the tables
kubectl create configmap db-init --from-file=database/init.sql

# create everything in the k8s folder
kubectl apply -f k8s/

# watch the pods start and which node each is on (-o wide), ctrl+c to stop watching (-w)
kubectl get pods -o wide -w

# wait for EXTERNAL-IP to show up (ctrl+c once it does), the app is then on http://EXTERNAL_IP
kubectl get service web -w

# save the external ip for the commands below
IP=EXTERNAL_IP

# optional: fill it with a demo house, log in as riley / password123
# (kubectl = backdate the payment dates through the db-0 pod)
bash seed.sh http://$IP kubectl

# phpmyadmin through Cloud Shell's Web Preview on port 8080 (local port 8080 -> service port 80)
kubectl port-forward service/pma 8080:80


### demo: load balancing, scaling, reliability, rollout, rollback

# hit /health 20 times, "host" shows which core-api pod answered
for i in $(seq 1 20); do curl -s http://$IP/api/core/health; echo; done

# scale core-api up to 4 pods, check where they went, then back to 2
kubectl scale deployment core-api --replicas 4
kubectl get pods -o wide
kubectl scale deployment core-api --replicas 2

# delete a pod (name from kubectl get pods), the deployment makes a new one
kubectl delete pod POD_NAME

# take a node out (name from kubectl get nodes): moves the app pods to the other node,
# skipping the per-node system pods (daemonsets)
kubectl drain NODE_NAME --ignore-daemonsets --pod-selector='app in (core-api,insights-api,web,worker)'

# let pods back onto the node
kubectl uncordon NODE_NAME

# rolling update core-api to 1.1.0 (container name = new image), one pod at a time
kubectl set image deployment/core-api core-api=$REGISTRY/core-api:1.1.0

# label this revision so rollout history shows what changed
kubectl annotate deployment/core-api kubernetes.io/change-cause="update core-api to 1.1.0" --overwrite

# watch the update finish, then check the version in /health
kubectl rollout status deployment/core-api
for i in $(seq 1 5); do curl -s http://$IP/api/core/health; echo; done

# list the revisions
kubectl rollout history deployment/core-api

# roll back to the previous revision (--to-revision=N for a specific one)
kubectl rollout undo deployment/core-api
kubectl rollout status deployment/core-api

# re-apply the yaml so it matches what's running again
kubectl apply -f k8s/core-api.yaml


### teardown (end of every session)

# delete everything from the yaml files, including the load balancer
kubectl delete -f k8s/

# delete the db disk, deleting the cluster doesn't always remove it
kubectl delete pvc --all

# then delete the cluster in the Console

# check nothing is left that costs money, both should be empty
gcloud compute disks list
gcloud compute forwarding-rules list
